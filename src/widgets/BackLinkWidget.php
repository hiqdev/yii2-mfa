<?php

namespace hiqdev\yii2\mfa\widgets;


use Yii;
use yii\base\Widget;
use yii\helpers\Html;
use yii\helpers\Json;

/**
 * Class BackTOTPLinkWidget
 * @package hiqdev\yii2\mfa\widgets
 */
class BackLinkWidget extends Widget
{
    private $options = [
        'id'    => 'back-link',
        'class' => 'text-secondary',
    ];

    /**
     * @inheritDoc
     */
    public function run()
    {
        $this->registerJs();

        $backLink = HTML::a(Yii::t('mfa', 'Back'), '#', $this->options);

        return "<div style='margin-top: 15px;'>$backLink</div>";
    }

    private function registerJs()
    {
        $referrer = Json::htmlEncode($this->getOwnReferrer());

        $this->view->registerJs(/** @lang JavaScript */"
            $('#back-link').on('click', () => {
                const phpReferrer = {$referrer};

                (phpReferrer === '') ? window.history.go(-1) : window.location.href = phpReferrer;
            });
        ");
    }

    /**
     * The Referer header is sent by whoever makes the request: only a page of this site is
     * followed, any other goes back through the browser history.
     */
    private function getOwnReferrer(): string
    {
        $request = Yii::$app->request;
        $referrer = (string) $request->referrer;
        $parts = parse_url($referrer);
        if ($parts === false || !in_array($parts['scheme'] ?? '', ['http', 'https'], true)) {
            return '';
        }

        return strcasecmp($parts['host'] ?? '', (string) $request->hostName) === 0 ? $referrer : '';
    }
}
