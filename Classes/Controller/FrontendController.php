<?php

declare(strict_types=1);
namespace In2code\Lux\Controller;

use In2code\Lux\Domain\Factory\VisitorFactory;
use In2code\Lux\Domain\Model\Visitor;
use In2code\Lux\Domain\Repository\PagevisitRepository;
use In2code\Lux\Domain\Service\ConfigurationService;
use In2code\Lux\Domain\Service\Email\SendAssetEmail4LinkService;
use In2code\Lux\Domain\Tracker\AttributeTracker;
use In2code\Lux\Domain\Tracker\CompanyTracker;
use In2code\Lux\Domain\Tracker\DownloadTracker;
use In2code\Lux\Domain\Tracker\EventTracker;
use In2code\Lux\Domain\Tracker\FrontenduserAuthenticationTracker;
use In2code\Lux\Domain\Tracker\LinkClickTracker;
use In2code\Lux\Domain\Tracker\LuxletterlinkAttributeTracker;
use In2code\Lux\Domain\Tracker\NewsTracker;
use In2code\Lux\Domain\Tracker\PageTracker;
use In2code\Lux\Domain\Tracker\SearchTracker;
use In2code\Lux\Events\AfterAnonymousTrackingEvent;
use In2code\Lux\Events\AfterTrackingEvent;
use In2code\Lux\Exception\FakeException;
use In2code\Lux\Utility\BackendUtility;
use In2code\Lux\Utility\ConfigurationUtility;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\LoggerInterface;
use Throwable;
use TYPO3\CMS\Core\Resource\ResourceFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Http\ForwardResponse;

class FrontendController extends AbstractFrontendController
{
    protected array $allowedActions = [
        'pageRequest',
        'eventTrackRequest',
        'searchRequest',
        'fieldListeningRequest',
        'formListeningRequest',
        'email4LinkRequest',
        'downloadRequest',
        'linkClickRequest',
        'redirectRequest',
        'abTestingRequest',
        'abTestingConversionFulfilledRequest',
    ];

    public function __construct(
        protected readonly ConfigurationService $configurationService,
        protected readonly CompanyTracker $companyTracker,
        protected readonly PageTracker $pageTracker,
        protected readonly EventTracker $eventTracker,
        protected readonly NewsTracker $newsTracker,
        protected readonly SearchTracker $searchTracker,
        protected readonly LoggerInterface $logger
    ) {
    }

    public function initializeDispatchRequestAction(): void
    {
        $this->assertRequiredArguments(['dispatchAction', 'identificator', 'arguments']);
        if (in_array($this->request->getArgument('dispatchAction'), $this->allowedActions) === false) {
            $this->propagateClientError('Action not allowed', 1518815149);
        }
    }

    public function dispatchRequestAction(
        string $dispatchAction,
        string $identificator,
        array $arguments
    ): ResponseInterface {
        if ($this->configurationService->getTypoScriptSettingsByPath('general.enable') !== '0') {
            return (new ForwardResponse($dispatchAction))
                ->withArguments(['identificator' => $identificator, 'arguments' => $arguments]);
        }
        return $this->jsonResponse(json_encode(['error' => true, 'status' => 'disabled']));
    }

    public function initializePageRequestAction(): void
    {
        $this->assertRequiredArguments(['identificator', 'arguments']);
        $arguments = $this->request->getArgument('arguments');
        if (is_array($arguments) === false || array_key_exists('referrer', $arguments) === false) {
            $this->propagateClientError('Required argument "arguments[referrer]" is not set', 1796907457);
        }
    }

    public function pageRequestAction(string $identificator, array $arguments): ResponseInterface
    {
        try {
            $visitor = $this->getVisitor($identificator);
            $this->callAdditionalTrackers($visitor, $arguments);
            $this->companyTracker->track($visitor);
            $pagevisit = $this->pageTracker->track($visitor, $arguments);
            $this->newsTracker->track($visitor, $arguments, $pagevisit);
            $this->searchTracker->track($visitor, $arguments, $pagevisit);
            return $this->jsonResponse(json_encode($this->afterAction($visitor)));
        } catch (Throwable $exception) {
            return $this->jsonResponse(json_encode($this->getError($exception)));
        }
    }

    /**
     * Is typically called manually in own JavaScript
     *
     * @param string $identificator
     * @param array $arguments
     * @return ResponseInterface
     * @noinspection PhpUnused
     */
    public function eventTrackRequestAction(string $identificator, array $arguments): ResponseInterface
    {
        try {
            $visitor = $this->getVisitor($identificator);
            $this->eventTracker->track($visitor, $arguments);
            return $this->jsonResponse(json_encode($this->afterAction($visitor)));
        } catch (Throwable $exception) {
            return $this->jsonResponse(json_encode($this->getError($exception)));
        }
    }

    /**
     * Is typically called manually in own JavaScript
     *
     * @param string $identificator
     * @param array $arguments
     * @return ResponseInterface
     * @noinspection PhpUnused
     */
    public function searchRequestAction(string $identificator, array $arguments): ResponseInterface
    {
        try {
            $visitor = $this->getVisitor($identificator);
            $pagevisitRepository = GeneralUtility::makeInstance(PagevisitRepository::class);
            $pagevisit = $pagevisitRepository->findByUid((int)$arguments['pageUid']);
            $this->searchTracker->track($visitor, $arguments, $pagevisit);
            return $this->jsonResponse(json_encode($this->afterAction($visitor)));
        } catch (Throwable $exception) {
            return $this->jsonResponse(json_encode($this->getError($exception)));
        }
    }

    public function fieldListeningRequestAction(string $identificator, array $arguments): ResponseInterface
    {
        try {
            $visitor = $this->getVisitor($identificator);
            $attributeTracker = GeneralUtility::makeInstance(
                AttributeTracker::class,
                $visitor,
                AttributeTracker::CONTEXT_FIELDLISTENING,
                (int)$arguments['pageUid']
            );
            $attributeTracker->addAttribute($arguments['key'], $arguments['value']);
            return $this->jsonResponse(json_encode($this->afterAction($visitor)));
        } catch (Throwable $exception) {
            return $this->jsonResponse(json_encode($this->getError($exception)));
        }
    }

    public function formListeningRequestAction(string $identificator, array $arguments): ResponseInterface
    {
        try {
            $visitor = $this->getVisitor($identificator);
            $values = json_decode($arguments['values'], true);
            if (is_array($values)) {
                $attributeTracker = GeneralUtility::makeInstance(
                    AttributeTracker::class,
                    $visitor,
                    AttributeTracker::CONTEXT_FORMLISTENING,
                    (int)$arguments['pageUid']
                );
                $attributeTracker->addAttributes($values);
            }
            return $this->jsonResponse(json_encode($this->afterAction($visitor)));
        } catch (Throwable $exception) {
            return $this->jsonResponse(json_encode($this->getError($exception)));
        }
    }

    public function email4LinkRequestAction(string $identificator, array $arguments): ResponseInterface
    {
        try {
            $visitor = $this->getVisitor($identificator, true);
            $attributeTracker = GeneralUtility::makeInstance(
                AttributeTracker::class,
                $visitor,
                AttributeTracker::CONTEXT_EMAIL4LINK,
                (int)$arguments['pageUid']
            );
            $values = json_decode((string)$arguments['values'], true);
            if (is_array($values)) {
                $allowedFields = GeneralUtility::trimExplode(
                    ',',
                    $this->settings['identification']['email4link']['form']['fields']['enabled'],
                    true
                );
                $attributeTracker->addAttributes($values, $allowedFields);
            }
            try {
                $resourceFactory = GeneralUtility::makeInstance(ResourceFactory::class);
                $file = $resourceFactory->retrieveFileOrFolderObject($arguments['href']);
            } catch (Throwable $exception) {
                $file = null;
            }
            $downloadTracker = GeneralUtility::makeInstance(DownloadTracker::class, $visitor);
            $downloadTracker->addDownload($arguments['href'], (int)$arguments['pageUid']);
            if ($arguments['sendEmail'] === 'true') {
                GeneralUtility::makeInstance(SendAssetEmail4LinkService::class, $visitor, $this->settings)
                    ->sendMail($arguments['href'], $file);
            }
            return $this->jsonResponse(json_encode($this->afterAction($visitor)));
        } catch (Throwable $exception) {
            return $this->jsonResponse(json_encode($this->getError($exception)));
        }
    }

    public function downloadRequestAction(string $identificator, array $arguments): ResponseInterface
    {
        try {
            $visitor = $this->getVisitor($identificator);
            $downloadTracker = GeneralUtility::makeInstance(DownloadTracker::class, $visitor);
            $downloadTracker->addDownload($arguments['href'], (int)$arguments['pageUid']);
            return $this->jsonResponse(json_encode($this->afterAction($visitor)));
        } catch (Throwable $exception) {
            return $this->jsonResponse(json_encode($this->getError($exception)));
        }
    }

    public function linkClickRequestAction(string $identificator, array $arguments): ResponseInterface
    {
        try {
            $visitor = $this->getVisitor($identificator);
            $linkClickTracker = GeneralUtility::makeInstance(LinkClickTracker::class, $visitor);
            $linkClickTracker->addLinkClick((int)$arguments['linklistenerIdentifier'], (int)$arguments['pageUid']);
            return $this->jsonResponse(json_encode($this->afterAction($visitor)));
        } catch (Throwable $exception) {
            return $this->jsonResponse(json_encode($this->getError($exception)));
        }
    }

    /**
     * The redirect is needed with and without an opt-in (empty identificator). Without a visitor (no opt-in, crawler,
     * blacklisted user agent) only AfterAnonymousTrackingEvent is dispatched: no visitor, no workflow, no log entry.
     */
    public function redirectRequestAction(string $identificator, array $arguments = []): ResponseInterface
    {
        try {
            $visitor = $this->getVisitorForRedirect($identificator);
            $results = $visitor !== null
                ? $this->afterAction($visitor, $arguments)
                : $this->afterAnonymousAction($arguments);
            return $this->jsonResponse(json_encode($results));
        } catch (Throwable $exception) {
            return $this->jsonResponse(json_encode($this->getError($exception)));
        }
    }

    protected function getVisitorForRedirect(string $identificator): ?Visitor
    {
        $visitor = null;
        if ($identificator !== '') {
            try {
                $visitor = $this->getVisitor($identificator);
            } catch (Throwable $exception) {
                // Crawlers and blacklisted user agents still need the redirect, but are not tracked
                $visitor = null;
            }
        }
        return $visitor;
    }

    /**
     * A/B testing visits are counted by LUX Enterprise when the page is delivered. With an opt-in, the visitor is added
     * to that visit by a listener of AfterTrackingEvent.
     */
    public function abTestingRequestAction(string $identificator, array $arguments): ResponseInterface
    {
        try {
            $visitor = $this->getVisitor($identificator);
            return $this->jsonResponse(json_encode($this->afterAction($visitor, $arguments)));
        } catch (Throwable $exception) {
            return $this->jsonResponse(json_encode($this->getError($exception)));
        }
    }

    public function abTestingConversionFulfilledRequestAction(
        string $identificator,
        array $arguments
    ): ResponseInterface {
        try {
            $visitor = $this->getVisitor($identificator);
            return $this->jsonResponse(json_encode($this->afterAction($visitor, $arguments)));
        } catch (Throwable $exception) {
            return $this->jsonResponse(json_encode($this->getError($exception)));
        }
    }

    public function initializeEmail4linkAction(): void
    {
        $this->assertRequiredArguments(['title', 'text', 'href']);
    }

    public function email4linkAction(
        string $title,
        string $text,
        string $href,
        array $arguments = []
    ): ResponseInterface {
        $this->view->assignMultiple([
            'download' => [
                'title' => $title,
                'text' => $text,
                'href' => $href,
                'arguments' => $arguments,
            ],
        ]);
        return $this->jsonResponse(json_encode(['html' => $this->view->render()]));
    }

    public function trackingOptOutAction(): ResponseInterface
    {
        return $this->htmlResponse();
    }

    /**
     * Track visitors with
     * - frontendlogin or from a
     * - luxletter-link
     *
     * @param Visitor $visitor
     * @param array $arguments
     * @return void
     */
    protected function callAdditionalTrackers(Visitor $visitor, array $arguments): void
    {
        $authTracker = GeneralUtility::makeInstance(
            FrontenduserAuthenticationTracker::class,
            $visitor,
            AttributeTracker::CONTEXT_FRONTENDUSER,
            (int)$arguments['pageUid']
        );
        $authTracker->trackByFrontenduserAuthentication();

        $luxletterTracker = GeneralUtility::makeInstance(
            LuxletterlinkAttributeTracker::class,
            $visitor,
            AttributeTracker::CONTEXT_LUXLETTERLINK,
            (int)$arguments['pageUid']
        );
        $luxletterTracker->trackFromLuxletterLink();
    }

    protected function afterAction(Visitor $visitor, array $arguments = []): array
    {
        /** @var AfterTrackingEvent $event */
        $event = $this->eventDispatcher->dispatch(
            new AfterTrackingEvent($visitor, $this->actionMethodName, $arguments)
        );
        return $event->getResults();
    }

    protected function afterAnonymousAction(array $arguments): array
    {
        /** @var AfterAnonymousTrackingEvent $event */
        $event = $this->eventDispatcher->dispatch(
            new AfterAnonymousTrackingEvent($this->actionMethodName, $arguments, $this->request)
        );
        return $event->getResults();
    }

    protected function getError(Throwable $exception): array
    {
        $this->eventDispatcher->dispatch(new AfterTrackingEvent(new Visitor(), 'error', ['error' => $exception]));
        if (BackendUtility::isBackendAuthentication() === false) {
            if (ConfigurationUtility::isExceptionLoggingActivated()) {
                // Log error to var/log/typo3_[hash].log
                $this->logger->warning('Error in FrontendController happened', [
                    'code' => $exception->getCode(),
                    'message' => $exception->getMessage(),
                ]);
            }
            $exception = new FakeException('Error happened', 1680200937);
        }
        return [
            'error' => true,
            'exception' => [
                'code' => $exception->getCode(),
                'message' => $exception->getMessage(),
            ],
        ];
    }

    protected function getVisitor(string $identificator, bool $tempVisitor = false): Visitor
    {
        $visitorFactory = GeneralUtility::makeInstance(VisitorFactory::class, $identificator, $tempVisitor);
        return $visitorFactory->getVisitor();
    }
}
