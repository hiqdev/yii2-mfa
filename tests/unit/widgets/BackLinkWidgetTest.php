<?php
/**
 * Multi-factor authentication for Yii2 projects
 *
 * @link      https://github.com/hiqdev/yii2-mfa
 * @package   yii2-mfa
 * @license   BSD-3-Clause
 * @copyright Copyright (c) 2016-2018, HiQDev (http://hiqdev.com/)
 */

namespace hiqdev\yii2\mfa\tests\unit\widgets;

use hiqdev\yii2\mfa\widgets\BackLinkWidget;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yii;
use yii\i18n\PhpMessageSource;
use yii\web\Application;
use yii\web\JqueryAsset;
use yii\web\View;

class BackLinkWidgetTest extends TestCase
{
    private const HOST = 'login.example.com';
    private const OWN_ADDRESS = 'https://' . self::HOST;

    protected function setUp(): void
    {
        $_SERVER['HTTP_HOST'] = self::HOST;
        $_SERVER['SERVER_NAME'] = self::HOST;
        $_SERVER['REQUEST_URI'] = '/mfa/totp/enable';
        $_SERVER['SCRIPT_NAME'] = '/index.php';
        $_SERVER['SCRIPT_FILENAME'] = __FILE__;
        new Application([
            'id' => 'mfa-unit-test',
            'basePath' => __DIR__,
            'components' => [
                'request' => ['cookieValidationKey' => 'unit-test', 'scriptFile' => __FILE__, 'scriptUrl' => '/index.php'],
                'assetManager' => ['bundles' => [JqueryAsset::class => false]],
                'i18n' => ['translations' => ['mfa' => ['class' => PhpMessageSource::class]]],
            ],
        ]);
    }

    protected function tearDown(): void
    {
        Yii::$app->getErrorHandler()->unregister();
        Yii::$app = null;
        unset($_SERVER['HTTP_REFERER']);
    }

    #[DataProvider('referrers')]
    public function testBackLinkFollowsOnlyAPageOfThisSite(string $referrer, string $expected): void
    {
        Yii::$app->urlManager->setHostInfo(self::OWN_ADDRESS);
        $_SERVER['HTTP_REFERER'] = $referrer;
        $view = new View();

        BackLinkWidget::widget(['view' => $view]);

        $this->assertSame($expected, $this->referrerInScript($view));
    }

    public static function referrers(): array
    {
        $own = 'https://' . self::HOST . '/site/account';

        return [
            'a page of this site' => [$own, $own],
            'a page of this site, host in capitals' => ['https://' . strtoupper(self::HOST) . '/', 'https://' . strtoupper(self::HOST) . '/'],
            'a page of this site, default port given' => ['https://' . self::HOST . ':443/totp/enable', 'https://' . self::HOST . ':443/totp/enable'],
            'this host over plain http' => ['http://' . self::HOST . '/totp/enable', ''],
            'this host on another port' => ['https://' . self::HOST . ':8443/totp/enable', ''],
            'another site naming this host as a user' => ['https://' . self::HOST . '@other.example/', ''],
            'a malformed address' => ['https://:80', ''],
            'another site' => ['https://other.example/', ''],
            'another site breaking out of the string' => ["https://other.example/';alert(1);//", ''],
            'a script link naming this site' => ['javascript:alert(1)//' . self::HOST, ''],
            'no referrer' => ['', ''],
        ];
    }

    public function testPageOfThisSiteCannotBreakOutOfTheScript(): void
    {
        Yii::$app->urlManager->setHostInfo(self::OWN_ADDRESS);
        $_SERVER['HTTP_REFERER'] = 'https://' . self::HOST . "/x';alert(1);//</script><script>alert(2)</script>";
        $view = new View();

        BackLinkWidget::widget(['view' => $view]);

        $script = implode('', $view->js[View::POS_READY]);
        $this->assertStringNotContainsString("';alert(1)", $script);
        $this->assertStringNotContainsString('</script>', $script);
        $this->assertSame($_SERVER['HTTP_REFERER'], $this->referrerInScript($view));
    }

    private function referrerInScript(View $view): string
    {
        $this->assertSame(1, preg_match('/const phpReferrer = (.*);/', implode('', $view->js[View::POS_READY]), $m));

        return json_decode($m[1], true, 512, JSON_THROW_ON_ERROR);
    }
}
