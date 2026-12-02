<?php

declare(strict_types=1);
namespace In2code\Lux\Domain\Factory\Ipinformation;

class InternetData extends AbstractIpinformation implements IpinformationInterface
{
    protected array $mapping = [
        'company.name' => 'org',
        'company.domain' => 'domain',
        'location.country_name' => 'country',
        'location.country' => 'countryCode',
        'location.city' => 'city',
        'location.latitude' => 'lat',
        'location.longitude' => 'lon',
        'location.postal_code' => 'zip',
        'location.region' => 'region',
    ];
}
