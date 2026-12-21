<?php

namespace App\Entity\DoctrineType\Suivi;

use App\Entity\Model\SuiviMetaData;
use App\Factory\Suivi\SuiviMetaDataFactory;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Exception\InvalidType;
use Doctrine\DBAL\Types\Type;

class SuiviMetaDataType extends Type
{
    public const string NAME = 'suivi_meta_data';

    public function getSQLDeclaration(array $column, AbstractPlatform $platform): string
    {
        return $platform->getJsonTypeDeclarationSQL($column);
    }

    public function convertToDatabaseValue($value, AbstractPlatform $platform): mixed
    {
        if (null === $value) {
            return null;
        }

        if (!$value instanceof SuiviMetaData) {
            throw InvalidType::new($value, self::NAME, ['null', SuiviMetaData::class]);
        }

        return json_encode($value->toArray());
    }

    public function convertToPHPValue($value, AbstractPlatform $platform): ?SuiviMetaData
    {
        if (null === $value) {
            return null;
        }

        return SuiviMetaDataFactory::createFromArray(json_decode($value, true));
    }

    public function getName(): string
    {
        return self::NAME;
    }

    public function requiresSQLCommentHint(AbstractPlatform $platform): bool
    {
        return true;
    }
}
