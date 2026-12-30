<?php

namespace App\Service\Gouv\Geo;

use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Communes servies par geo.api.gouv.fr (API Découpage administratif).
 * Les noms sont ceux du Code officiel géographique (COG) de l'INSEE, repris par la BAN :
 * c'est la référence pour le nom des communes de la table commune.
 */
class GeoCommuneService
{
    private const string API_URL = 'https://geo.api.gouv.fr/communes?fields=nom,code&format=json';
    private const string API_URL_ARRONDISSEMENTS = 'https://geo.api.gouv.fr/communes?fields=nom,code&format=json&type=arrondissement-municipal';
    private const string API_URL_COMMUNE = 'https://geo.api.gouv.fr/communes/%s?fields=nom,codesPostaux';

    /** @var array<string, string>|null */
    private ?array $namesByInsee = null;

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Nom officiel (COG) et codes postaux d'une commune (ou d'un arrondissement municipal), en un appel unitaire :
     * à utiliser pour une seule commune, plutôt que de charger la liste complète avec getName.
     * Retourne null si le code INSEE n'existe pas dans le COG ou si l'API est indisponible.
     *
     * @return array{nom: string, codesPostaux: array<string>}|null
     */
    public function fetchCommune(string $codeInsee): ?array
    {
        try {
            $response = $this->httpClient->request('GET', \sprintf(self::API_URL_COMMUNE, urlencode($codeInsee)));
            if (Response::HTTP_OK === $response->getStatusCode()) {
                $data = $response->toArray();
                if (empty($data['nom'])) {
                    return null;
                }

                return ['nom' => $data['nom'], 'codesPostaux' => $data['codesPostaux'] ?? []];
            }
        } catch (\Throwable $exception) {
            $this->logger->error($exception->getMessage());
        }

        return null;
    }

    /**
     * Nom officiel de la commune (ou de l'arrondissement municipal) pour ce code INSEE,
     * null si le code INSEE n'existe pas (ou plus) dans le COG.
     *
     * @throws \RuntimeException si la liste des communes ne peut pas être récupérée
     */
    public function getName(string $codeInsee): ?string
    {
        return $this->getNamesByInsee()[$codeInsee] ?? null;
    }

    /**
     * @return array<string, string>
     */
    private function getNamesByInsee(): array
    {
        if (null !== $this->namesByInsee) {
            return $this->namesByInsee;
        }

        $namesByInsee = [];
        foreach ([self::API_URL, self::API_URL_ARRONDISSEMENTS] as $url) {
            try {
                $communes = $this->httpClient->request('GET', $url)->toArray();
            } catch (\Throwable $exception) {
                throw new \RuntimeException(\sprintf('Impossible de récupérer la liste des communes du COG (%s) : %s', $url, $exception->getMessage()), 0, $exception);
            }
            foreach ($communes as $commune) {
                $namesByInsee[$commune['code']] = $commune['nom'];
            }
        }

        if (empty($namesByInsee)) {
            throw new \RuntimeException('La liste des communes du COG est vide.');
        }

        return $this->namesByInsee = $namesByInsee;
    }
}
