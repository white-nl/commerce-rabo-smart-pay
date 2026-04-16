<?php

namespace white\rabo\smart\pay\services;

use Craft;
use craft\base\Component;
use craft\helpers\Db;
use white\rabo\smart\pay\models\AccessToken;
use white\rabo\smart\pay\records\AccessToken as AccessTokenRecord;

class AccessTokens extends Component
{
    public function getActiveAccessToken(): ?AccessToken
    {
        $record = AccessTokenRecord::find()
            ->where(['>', 'validUntil', Db::prepareDateForDb(new \DateTime())])
            ->orderBy(['validUntil' => SORT_DESC])
            ->one();

        return $record != null ? new AccessToken($record->toArray()) : null;
    }

    /**
     * @param AccessToken $accessToken
     * @return bool
     * @throws \yii\db\Exception
     */
    public function saveAccessToken(AccessToken $accessToken): bool
    {
        if (isset($accessToken->id)) {
            $record = AccessTokenRecord::findOne($accessToken->id);
        } else {
            $record = new AccessTokenRecord();
        }


        $record->token = base64_encode(Craft::$app->getSecurity()->encryptByKey($accessToken->token));
        $record->validUntil = $accessToken->validUntil;
        $record->duration = $accessToken->duration;

        $record->validate();
        $accessToken->addErrors($record->getErrors());

        if (!$record->save()) {
            return false;
        }

        $accessToken->id = $record->getAttribute('id');

        return true;
    }

    public function deleteAccessTokenById(int $id): bool
    {
        $accessToken = AccessTokenRecord::findOne($id);
        if (!$accessToken) {
            return true;
        }

        if (!$accessToken->delete()) {
            return false;
        }

        return true;
    }

    public function deleteExpiredAccessTokens(): void
    {
        $records = AccessTokenRecord::find()
            ->where(['<', 'validUntil', Db::prepareDateForDb(new \DateTime())])
            ->all();
        foreach ($records as $record) {
            $this->deleteAccessTokenById($record['id']);
        }
    }
}
