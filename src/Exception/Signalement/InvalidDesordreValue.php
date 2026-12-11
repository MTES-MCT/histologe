<?php

namespace App\Exception\Signalement;

class InvalidDesordreValue extends \Exception
{
    public function __construct(string $slug, mixed $value)
    {
        parent::__construct(\sprintf(
            'Valeur inattendue pour %s : %s',
            $slug,
            json_encode($value, \JSON_UNESCAPED_UNICODE),
        ));
    }
}
