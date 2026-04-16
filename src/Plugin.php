<?php

namespace white\rabo\smart\pay;

use craft\base\Plugin as BasePlugin;
use craft\commerce\services\Gateways;
use craft\events\RegisterComponentTypesEvent;
use white\rabo\smart\pay\gateways\Gateway;
use white\rabo\smart\pay\services\AccessTokens;
use yii\base\Event;

/**
 * Rabo Smart Pay plugin
 *
 * @property AccessTokens $accessTokens
 *
 * @method static Plugin getInstance()
 * @author WHITE Digital Agency
 * @copyright WHITE Digital Agency
 * @license https://craftcms.github.io/license/ Craft License
 */
class Plugin extends BasePlugin
{
    public string $schemaVersion = '1.0.0';

    public static function config(): array
    {
        return [
            'components' => [
                'accessTokens' => ['class' => AccessTokens::class],
            ],
        ];
    }

    public function init(): void
    {
        parent::init();

        Event::on(
            Gateways::class,
            Gateways::EVENT_REGISTER_GATEWAY_TYPES,
            static function(RegisterComponentTypesEvent $event): void {
                $event->types[] = Gateway::class;
            }
        );
    }
}
