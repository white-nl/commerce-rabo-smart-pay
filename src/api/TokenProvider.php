<?php

namespace white\rabo\smart\pay\api;

use white\rabo\smart\pay\models\AccessToken;
use white\rabo\smart\pay\Plugin;

class TokenProvider extends \nl\rabobank\gict\payments_savings\omnikassa_sdk\connector\TokenProvider
{
    private array $_map;

    public function __construct($refreshToken)
    {
        $accessToken = Plugin::getInstance()->accessTokens->getActiveAccessToken();
        if ($accessToken) {
            $this->_map = [
                static::ACCESS_TOKEN => \Craft::$app->getSecurity()->decryptByKey(base64_decode($accessToken->token)),
                static::ACCESS_TOKEN_VALID_UNTIL => $accessToken->validUntil->format(\DateTime::ATOM),
                static::ACCESS_TOKEN_DURATION => $accessToken->duration,
            ];
        }
        $this->setValue(static::REFRESH_TOKEN, $refreshToken);
    }

    protected function getValue($key)
    {
        return $this->_map[$key] ?? null;
    }

    protected function setValue($key, $value): void
    {
        $this->_map[$key] = $value;
    }

    protected function flush(): void
    {
        $accessToken = new AccessToken([
            'token' => $this->_map[static::ACCESS_TOKEN] ?? null,
            'refreshToken' => $this->_map[static::REFRESH_TOKEN] ?? null,
            'validUntil' => isset($this->_map[static::ACCESS_TOKEN_VALID_UNTIL]) ? new \DateTime($this->_map[static::ACCESS_TOKEN_VALID_UNTIL]) : null,
            'duration' => $this->_map[static::ACCESS_TOKEN_DURATION] ?? null,
        ]);
        Plugin::getInstance()->accessTokens->saveAccessToken($accessToken);
        Plugin::getInstance()->accessTokens->deleteExpiredAccessTokens();
    }
}
