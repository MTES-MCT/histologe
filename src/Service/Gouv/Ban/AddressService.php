<?php

namespace App\Service\Gouv\Ban;

use App\Service\Gouv\Ban\Response\BanAddress;
use App\Service\Gouv\Ban\Response\Poi;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class AddressService
{
    private const string API_URL = 'https://data.geopf.fr/geocodage/search/?q=';
    private const string API_PARAM_LIMIT = '&limit=1';
    private const string GEO_API_COMMUNE_URL = 'https://geo.api.gouv.fr/communes/%s?fields=codesPostaux';
    public const float SCORE_IF_BAN_ID_ACCEPTED = 0.9;

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @return array<string, mixed>|null
     */
    public function searchAddress(string $query, int $limit = 1): ?array
    {
        try {
            $url = self::API_URL.urlencode($query).'&limit='.$limit;
            $response = $this->httpClient->request('GET', $url);

            if (Response::HTTP_OK === $response->getStatusCode()) {
                return $response->toArray();
            }
        } catch (\Throwable $exception) {
            $this->logger->error($exception->getMessage());
        }

        return null;
    }

    public function getMunicipalityByCityCode(string $cityName, string $cityCode): ?Poi
    {
        try {
            $url = self::API_URL.urlencode($cityName).'&citycode='.urlencode($cityCode).'&index=poi&category=commune&autocomplete=0'.self::API_PARAM_LIMIT;
            $response = $this->httpClient->request('GET', $url);
            if (Response::HTTP_OK === $response->getStatusCode() && !empty($response->toArray()['features'])) {
                return new Poi($response->toArray());
            }
            $url = self::API_URL.urlencode($cityName).'&citycode='.urlencode($cityCode).'&index=poi&category=arrondissement municipal&autocomplete=0'.self::API_PARAM_LIMIT;
            $response = $this->httpClient->request('GET', $url);
            if (Response::HTTP_OK === $response->getStatusCode()) {
                return new Poi($response->toArray());
            }
        } catch (\Throwable $exception) {
            $this->logger->error($exception->getMessage());
        }

        return null;
    }

    /**
     * @return array<string>
     */
    public function getPostCodesByCityCode(string $cityCode): array
    {
        try {
            $response = $this->httpClient->request('GET', sprintf(self::GEO_API_COMMUNE_URL, urlencode($cityCode)));
            if (Response::HTTP_OK === $response->getStatusCode()) {
                return $response->toArray()['codesPostaux'] ?? [];
            }
        } catch (\Throwable $exception) {
            $this->logger->error($exception->getMessage());
        }

        return [];
    }

    public function getAddress(string $address): BanAddress
    {
        return new BanAddress($this->searchAddress($address));
    }

    public function getAddressForCityAndPostCode(string $city, string $postcode): BanAddress
    {
        $query = $postcode.' '.$city;
        $results = $this->searchAddress($query, 10);

        foreach ($results['features'] ?? [] as $feature) {
            if (($feature['properties']['postcode'] ?? null) === $postcode) {
                return new BanAddress(['features' => [$feature]]);
            }
        }

        return new BanAddress($results);
    }

    public function getAcceptableBanAddress(string $address): ?BanAddress
    {
        $addressResult = $this->getAddress($address);
        if ($addressResult->getScore() > self::SCORE_IF_BAN_ID_ACCEPTED) {
            return $addressResult;
        }

        return null;
    }
}
