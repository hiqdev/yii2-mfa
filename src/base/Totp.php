<?php
/**
 * Multi-factor authentication for Yii2 projects
 *
 * @link      https://github.com/hiqdev/yii2-mfa
 * @package   yii2-mfa
 * @license   BSD-3-Clause
 * @copyright Copyright (c) 2016-2018, HiQDev (http://hiqdev.com/)
 */

namespace hiqdev\yii2\mfa\base;

class Totp extends \yii\base\BaseObject
{
    private const VERIFIED_SESSION_KEY = 'totp-verified';

    public $workerClass;

    public $issuer;

    public $digits = 6;

    public $period = 30;

    public $algorithm = 'sha1';

    public $qrcodeProvider;

    public $rngProvider;

    public $tmpSecretTimeout = 3600;

    public $module;

    protected $_worker;

    protected $_secret;

    public function getWorker()
    {
        if ($this->_worker === null) {
            $class = $this->workerClass;
            $qrcodeProvider = is_string($this->qrcodeProvider)
                ? new $this->qrcodeProvider()
                : $this->qrcodeProvider;
            $this->_worker = new $class(
                $this->issuer, $this->digits, $this->period, $this->algorithm,
                $qrcodeProvider, $this->rngProvider
            );
        }

        return $this->_worker;
    }

    public function __call($name, $params)
    {
        return call_user_func_array([$this->getWorker(), $name], $params);
    }

    public function removeSecret()
    {
        $this->_secret = null;
        $this->module->sessionRemove('totp-tmp-secret');
        $this->module->sessionRemove('totp-tmp-expires');
    }

    public function getSecret()
    {
        if ($this->_secret === null) {
            $expires = $this->module->sessionGet('totp-tmp-expires') ?: 0;
            if (time() < $expires) {
                $this->_secret = $this->module->sessionGet('totp-tmp-secret');
            }
        }
        if ($this->_secret === null) {
            $this->_secret = $this->createSecret();
            $this->module->sessionSet('totp-tmp-secret', $this->_secret);
            $this->module->sessionSet('totp-tmp-expires', time() + $this->tmpSecretTimeout);
        }

        return $this->_secret;
    }

    public function isVerifiedFor($userId): bool
    {
        $verifiedId = $this->module->sessionGet(self::VERIFIED_SESSION_KEY);

        return is_scalar($verifiedId) && !is_bool($verifiedId)
            && (string) $verifiedId !== '' && (string) $verifiedId === (string) $userId;
    }

    public function setVerifiedFor($userId): void
    {
        $this->module->sessionSet(self::VERIFIED_SESSION_KEY, (string) $userId);
    }

    public function forgetVerificationOfOthersThan($userId): void
    {
        if (!$this->isVerifiedFor($userId)) {
            $this->module->sessionRemove(self::VERIFIED_SESSION_KEY);
        }
    }
}
