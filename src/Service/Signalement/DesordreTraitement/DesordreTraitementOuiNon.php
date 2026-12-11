<?php

namespace App\Service\Signalement\DesordreTraitement;

use App\Entity\DesordrePrecision;
use App\Exception\Signalement\InvalidDesordreValue;
use App\Repository\DesordrePrecisionRepository;

class DesordreTraitementOuiNon implements DesordreTraitementInterface
{
    public function __construct(
        private readonly DesordrePrecisionRepository $desordrePrecisionRepository,
    ) {
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array<DesordrePrecision|null>
     *
     * @throws InvalidDesordreValue
     */
    public function findDesordresPrecisionsBy(array $payload, string $slug): array
    {
        if (!\array_key_exists($slug, $payload)) {
            return [];
        }

        // Il semble que certaines extensions modifient la 'value' des inputs radio, ce qui peut provoquer des erreurs de validation.
        // Une absence de réponse est assimilée à « ne sait pas »,
        // toute autre valeur est rejetée
        $suffix = match ($payload[$slug]) {
            'oui' => '_oui',
            'non' => '_non',
            'nsp', null, '' => '_nsp',
            default => throw new InvalidDesordreValue($slug, $payload[$slug]),
        };

        return [
            $this->desordrePrecisionRepository->findOneBy(['desordrePrecisionSlug' => $slug.$suffix]),
        ];
    }
}
