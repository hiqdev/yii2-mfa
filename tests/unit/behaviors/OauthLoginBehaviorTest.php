<?php
declare(strict_types=1);

namespace hiqdev\yii2\mfa\tests\unit\behaviors;

use hiqdev\yii2\mfa\base\ApiMfaIdentityInterface;
use hiqdev\yii2\mfa\base\MfaIdentityInterface;
use hiqdev\yii2\mfa\behaviors\OauthLoginBehavior;
use hiqdev\yii2\mfa\Module;
use hiqdev\yii2\mfa\tests\unit\InMemorySession;
use PHPUnit\Framework\TestCase;
use RobThree\Auth\TwoFactorAuth;
use Yii;
use yii\base\Action;
use yii\web\Application;
use yii\web\Controller;
use yii\web\User;

class OauthLoginBehaviorTest extends TestCase
{
    private const OWNER_IP = '192.0.2.10';
    private const OTHER_IP = '198.51.100.20';
    private const ALLOWED_NETWORK = '192.0.2.0/24';

    protected function setUp(): void
    {
        $_SESSION = [];
        $_SERVER['REMOTE_ADDR'] = self::OWNER_IP;
        TokenOwnerIdentity::$allowedIps = [];
        new Application([
            'id' => 'mfa-test',
            'basePath' => __DIR__,
            'components' => [
                'request' => ['cookieValidationKey' => 'test', 'scriptUrl' => '/index.php'],
                'user' => ['identityClass' => TokenOwnerIdentity::class],
                'session' => ['class' => InMemorySession::class],
            ],
            'modules' => [
                'mfa' => [
                    'class' => Module::class,
                    'totp' => ['workerClass' => TwoFactorAuth::class],
                ],
            ],
        ]);
    }

    protected function tearDown(): void
    {
        Yii::$app = null;
        Yii::$container = new \yii\di\Container();
        $_SESSION = [];
        $_POST = [];
        unset($_SERVER['REQUEST_METHOD']);
    }

    public function testTokenOwnerActsAsTheApplicationUser(): void
    {
        $this->givenToken(TokenOwnerIdentity::TOKEN);

        $passed = $this->behavior()->beforeAction($this->action());

        $this->assertTrue($passed);
        $this->assertSame(TokenOwnerIdentity::ID, (string) Yii::$app->user->getId());
    }

    public function testTokenOwnerFromAnAddressTheAccountDoesNotAllowIsRefused(): void
    {
        $this->givenUserComponentBoundInContainer();
        TokenOwnerIdentity::$allowedIps = [self::ALLOWED_NETWORK];
        $_SERVER['REMOTE_ADDR'] = self::OTHER_IP;
        $this->givenToken(TokenOwnerIdentity::TOKEN);

        $passed = $this->behavior()->beforeAction($this->action());

        $this->assertFalse($passed);
        $this->assertTrue(Yii::$app->user->getIsGuest());
        $this->assertSame(403, Yii::$app->response->getStatusCode());
        $this->assertSame(['_error' => 'ip_not_allowed'], Yii::$app->response->data);
    }

    public function testTokenOwnerFromAnAllowedAddressPasses(): void
    {
        $this->givenUserComponentBoundInContainer();
        TokenOwnerIdentity::$allowedIps = [self::ALLOWED_NETWORK];
        $this->givenToken(TokenOwnerIdentity::TOKEN);

        $passed = $this->behavior()->beforeAction($this->action());

        $this->assertTrue($passed);
    }

    public function testInvalidTokenIsRefused(): void
    {
        $this->givenUserComponentBoundInContainer();
        $this->givenToken('unknown');

        $passed = $this->behavior()->beforeAction($this->action());

        $this->assertFalse($passed);
        $this->assertSame(400, Yii::$app->response->getStatusCode());
        $this->assertSame(['_error' => 'invalid_token'], Yii::$app->response->data);
    }

    public function testTemporarySecretLeftInTheSessionIsNotGivenToTheTokenOwner(): void
    {
        $this->givenUserComponentBoundInContainer();
        $leftSecret = $this->totp()->getSecret();
        $this->freshTotp();
        $this->givenToken(TokenOwnerIdentity::TOKEN);

        $this->behavior()->beforeAction($this->action());

        $this->assertNotSame($leftSecret, $this->totp()->getSecret());
    }

    public function testTemporarySecretCachedByTheSameTotpIsNotGivenToTheTokenOwner(): void
    {
        $this->givenUserComponentBoundInContainer();
        $leftSecret = $this->totp()->getSecret();
        $this->givenToken(TokenOwnerIdentity::TOKEN);

        $this->behavior()->beforeAction($this->action());

        $this->assertNotSame($leftSecret, $this->totp()->getSecret());
    }

    public function testTokenIdentityIsNotStoredInTheSessionWhileTheActionRuns(): void
    {
        $this->givenUserComponentBoundInContainer();
        $this->givenToken(TokenOwnerIdentity::TOKEN);

        $this->behavior()->beforeAction($this->action());

        $this->assertSame(TokenOwnerIdentity::ID, Yii::$app->user->getId());
        $this->assertArrayNotHasKey('__id', $_SESSION);
        $this->assertArrayNotHasKey('MFA-totp-verified', $_SESSION);
    }

    public function testTokenRequestLeavesNeitherIdentityNorSecretBehind(): void
    {
        $this->givenUserComponentBoundInContainer();
        $this->givenToken(TokenOwnerIdentity::TOKEN);
        $behavior = $this->behavior();
        $action = $this->action();
        $behavior->beforeAction($action);
        $this->totp()->getSecret();

        $behavior->afterAction($action, null);

        $this->assertTrue(Yii::$app->user->getIsGuest());
        $this->assertArrayNotHasKey('__id', $_SESSION);
        $this->assertArrayNotHasKey('MFA-totp-tmp-secret', $_SESSION);
    }

    private function givenUserComponentBoundInContainer(): void
    {
        $user = Yii::$app->getUser();
        Yii::$container->set(User::class, static fn() => $user);
    }

    private function givenToken(string $token): void
    {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = ['access_token' => $token];
    }

    private function behavior(): OauthLoginBehavior
    {
        return Yii::createObject(OauthLoginBehavior::class);
    }

    private function action(): Action
    {
        return new Action('api-enable', new Controller('totp', Yii::$app->getModule('mfa')));
    }

    private function totp(): \hiqdev\yii2\mfa\base\Totp
    {
        return Yii::$app->getModule('mfa')->getTotp();
    }

    private function freshTotp(): void
    {
        Yii::$app->getModule('mfa')->setTotp(['workerClass' => TwoFactorAuth::class]);
    }
}

class TokenOwnerIdentity implements MfaIdentityInterface, ApiMfaIdentityInterface
{
    public const ID = '1001';
    public const TOKEN = 'token-of-the-owner';

    public static array $allowedIps = [];

    private string $temporarySecret = '';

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
        return 'owner';
    }

    public function getAllowedIps(): array
    {
        return self::$allowedIps;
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
        return $this->temporarySecret;
    }

    public function setTemporarySecret(?string $secret): void
    {
        $this->temporarySecret = (string) $secret;
    }

    public function save(): bool
    {
        return true;
    }
}
