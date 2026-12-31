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

    private function getOwnReferrer(): string
    {
        $referrer = (string) Yii::$app->request->referrer;
        $origin = $this->originOf($referrer);

        return $origin !== null && $origin === $this->originOf(Yii::$app->urlManager->getHostInfo()) ? $referrer : '';
    }

    private function originOf(string $url): ?string
    {
        $parts = parse_url($url);
        if (!is_array($parts)) {
            return null;
        }
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $defaultPort = ['http' => 80, 'https' => 443][$scheme] ?? null;
        if ($defaultPort === null || empty($parts['host'])) {
            return null;
        }

        return $scheme . '://' . strtolower($parts['host']) . ':' . ($parts['port'] ?? $defaultPort);
    }
}
