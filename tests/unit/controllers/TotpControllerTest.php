<?php
declare(strict_types=1);

namespace hiqdev\yii2\mfa\tests\unit\controllers;

use hiqdev\yii2\mfa\base\ApiMfaIdentityInterface;
use hiqdev\yii2\mfa\base\MfaIdentityInterface;
use hiqdev\yii2\mfa\controllers\TotpController;
use hiqdev\yii2\mfa\Module;
use PHPUnit\Framework\TestCase;
use RobThree\Auth\TwoFactorAuth;
use Yii;
use yii\base\InlineAction;
use yii\di\Container;
use yii\web\Application;
use yii\web\BadRequestHttpException;
use yii\web\Session;
use yii\web\User;

class TotpControllerTest extends TestCase
{
    private const API_ACTION = 'api-temporary-secret';

    protected function setUp(): void
    {
        $_SESSION = [];
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['REMOTE_ADDR'] = '192.0.2.10';
        new Application([
            'id' => 'mfa-test',
            'basePath' => __DIR__,
            'components' => [
                'request' => ['cookieValidationKey' => 'test', 'scriptUrl' => '/index.php'],
                'user' => ['identityClass' => ApiCaller::class],
                'session' => ['class' => InMemorySession::class],
            ],
            'modules' => [
                'mfa' => [
                    'class' => Module::class,
                    'totp' => ['workerClass' => TwoFactorAuth::class],
                ],
            ],
        ]);
        $user = Yii::$app->getUser();
        Yii::$container->set(User::class, static fn() => $user);
    }

    protected function tearDown(): void
    {
        Yii::$app = null;
        Yii::$container = new Container();
        $_SESSION = [];
        $_POST = [];
        unset($_SERVER['REQUEST_METHOD'], $_SERVER['REMOTE_ADDR']);
    }

    public function testApiCallWithAccessTokenNeedsNoCsrfToken(): void
    {
        $_POST = ['access_token' => ApiCaller::TOKEN];

        $passed = $this->runFilters(self::API_ACTION);

        $this->assertTrue($passed);
    }

    public function testApiCallWithBrowserSessionAndWithoutCsrfTokenIsRefused(): void
    {
        Yii::$app->getUser()->setIdentity(new ApiCaller());

        $this->expectException(BadRequestHttpException::class);

        $this->runFilters(self::API_ACTION);
    }

    public function testPageWithoutCsrfTokenIsRefused(): void
    {
        Yii::$app->getUser()->setIdentity(new ApiCaller());

        $this->expectException(BadRequestHttpException::class);

        $this->runFilters('disable');
    }

    private function runFilters(string $actionId): bool
    {
        $controller = new TotpController('totp', Yii::$app->getModule('mfa'));

        return $controller->beforeAction(new InlineAction($actionId, $controller, 'actionIndex'));
    }
}

class InMemorySession extends Session
{
    public function open()
    {
    }

    public function close()
    {
    }

    public function getIsActive()
    {
        return true;
    }

    public function regenerateID($deleteOldSession = false)
    {
    }
}

class ApiCaller implements MfaIdentityInterface, ApiMfaIdentityInterface
{
    public const ID = '1001';
    public const TOKEN = 'token-of-the-caller';

    public static function findIdentity($id)
    {
        return (string) $id === self::ID ? new self() : null;
    }

    public static function findIdentityByAccessToken($token, $type = null)
    {
        return $token === self::TOKEN ? new self() : null;
    }

    public function getId()
    {
        return self::ID;
    }

    public function getAuthKey()
    {
        return null;
    }

    public function validateAuthKey($authKey)
    {
        return false;
    }

    public function getUsername(): string
    {
        return 'caller';
    }

    public function getAllowedIps(): array
    {
        return [];
    }

    public function addAllowedIp(string $allowedIp): void
    {
    }

    public function getTotpSecret(): string
    {
        return '';
    }

    public function setTotpSecret(string $secret): void
    {
    }

    public function getTemporarySecret(): ?string
    {
        return null;
    }

    public function setTemporarySecret(?string $secret): void
    {
    }

    public function save(): bool
    {
        return true;
    }
}
