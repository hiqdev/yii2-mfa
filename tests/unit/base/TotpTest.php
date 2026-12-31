<?php
/**
 * Multi-factor authentication for Yii2 projects
 *
 * @link      https://github.com/hiqdev/yii2-mfa
 * @package   yii2-mfa
 * @license   BSD-3-Clause
 * @copyright Copyright (c) 2016-2018, HiQDev (http://hiqdev.com/)
 */

namespace hiqdev\yii2\mfa\tests\unit\base;

use hiqdev\yii2\mfa\base\Totp;
use PHPUnit\Framework\TestCase;

class TotpTest extends TestCase
{
    private const USER_ID = '1001';
    private const OTHER_USER_ID = '1002';

    private Totp $totp;

    private object $session;

    protected function setUp(): void
    {
        $this->session = new class {
            public array $data = [];

            public function sessionGet($name)
            {
                return $this->data[$name] ?? null;
            }

            public function sessionSet($name, $value): void
            {
                $this->data[$name] = $value;
            }

            public function sessionRemove($name): void
            {
                unset($this->data[$name]);
            }
        };
        $this->totp = new Totp();
        $this->totp->module = $this->session;
    }

    public function testCodePassedByAUserCountsForThatUser(): void
    {
        $this->totp->setVerifiedFor(self::USER_ID);

        $this->assertTrue($this->totp->isVerifiedFor(self::USER_ID));
        $this->assertTrue($this->totp->isVerifiedFor((int) self::USER_ID));
    }

    public function testCodePassedByAUserDoesNotCountForAnotherUser(): void
    {
        $this->totp->setVerifiedFor(self::USER_ID);

        $this->assertFalse($this->totp->isVerifiedFor(self::OTHER_USER_ID));
    }

    public function testNoUserIsVerifiedBeforeAnyCodeIsPassed(): void
    {
        $this->assertFalse($this->totp->isVerifiedFor(self::USER_ID));
    }

    public function testFlagWithoutAUserLeftByOlderVersionsCountsForNobody(): void
    {
        $this->session->data['totp-verified'] = true;

        $this->assertFalse($this->totp->isVerifiedFor(self::USER_ID));
        $this->assertFalse($this->totp->isVerifiedFor('1'));
    }

    public function testSigningInAsAnotherUserEndsTheVerificationOfThePreviousOne(): void
    {
        $this->totp->setVerifiedFor(self::USER_ID);

        $this->totp->forgetVerificationOfOthersThan(self::OTHER_USER_ID);

        $this->assertFalse($this->totp->isVerifiedFor(self::USER_ID));
    }

    public function testSigningInAgainAsTheVerifiedUserKeepsTheVerification(): void
    {
        $this->totp->setVerifiedFor(self::USER_ID);

        $this->totp->forgetVerificationOfOthersThan(self::USER_ID);

        $this->assertTrue($this->totp->isVerifiedFor(self::USER_ID));
    }
}
