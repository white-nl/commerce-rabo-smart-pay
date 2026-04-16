<?php

namespace white\rabo\smart\pay\models;

use craft\base\Model;

class AccessToken extends Model
{
    /** @var int */
    public int $id;

    /** @var string */
    public string $token;

    /** @var string */
    public string $refreshToken;

    /** @var \DateTime */
    public \DateTime $validUntil;

    /** @var int */
    public int $duration;

    public function __construct($config = [])
    {
        parent::__construct($config);
    }

    public function rules(): array
    {
        return [
            [['token', 'refreshToken', 'validUntil', 'duration'], 'required'],
            [['duration'], 'integer'],
            [['validUntil'], 'datetime'],
            [['token', 'refreshToken'], 'string'],
        ];
    }
}
