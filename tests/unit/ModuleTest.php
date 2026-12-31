<?php
declare(strict_types=1);

namespace hiqdev\yii2\mfa\tests\unit;

use hiqdev\yii2\mfa\base\MfaIdentityInterface;
use hiqdev\yii2\mfa\exceptions\TotpVerificationFailedException;
use hiqdev\yii2\mfa\Module;
use hiqdev\yii2\mfa\tests\unit\behaviors\InMemorySession;
use PHPUnit\Framework\TestCase;
use RobThree\Auth\TwoFactorAuth;
use Yii;
use yii\web\Application;

class ModuleTest extends TestCase
{
    protected function setUp(): void
    {
        $_SESSION = [];
        new Application([
            'id' => 'mfa-test',
            'basePath' => __DIR__,
            'components' => [
                'request' => ['cookieValidationKey' => 'test', 'scriptUrl' => '/index.php'],
                'user' => ['identityClass' => SessionUser::class],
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
    }

    public function testCodeIsAskedAgainAfterSigningInAsAUserWithoutTotpAndBack(): void
    {
        $withTotp = new SessionUser(SessionUser::WITH_TOTP_ID, 'SECRET');
        $withoutTotp = new SessionUser(SessionUser::WITHOUT_TOTP_ID, '');
        $this->givenCodePassedBy($withTotp);
        $this->module()->setHalfUser($withoutTotp);
        $this->module()->validateTotp($withoutTotp);

        $this->module()->setHalfUser($withTotp);

        $this->expectException(TotpVerificationFailedException::class);
        $this->module()->validateTotp($withTotp);
    }

    public function testPassedCodeCountsWhenTheSameUserSignsInAgain(): void
    {
        $withTotp = new SessionUser(SessionUser::WITH_TOTP_ID, 'SECRET');
        $this->givenCodePassedBy($withTotp);

        $this->module()->setHalfUser($withTotp);

        $this->module()->validateTotp($withTotp);
        $this->addToAssertionCount(1);
    }

    private function givenCodePassedBy(SessionUser $user): void
    {
        $this->module()->setHalfUser($user);
        $this->module()->getTotp()->setVerifiedFor($user->getId());
    }

    private function module(): Module
    {
        return Yii::$app->getModule('mfa');
    }
}

class SessionUser implements MfaIdentityInterface
{
    public const WITH_TOTP_ID = '2001';
    public const WITHOUT_TOTP_ID = '2002';

    public function __construct(private readonly string $id, private readonly string $totpSecret)
    {
    }

    public static function findIdentity($id)
    {
        return null;
    }

    public static function findIdentityByAccessToken($token, $type = null)
    {
        return null;
    }

    public function getId()
    {
        return $this->id;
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
        return 'user' . $this->id;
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
        return $this->totpSecret;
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
