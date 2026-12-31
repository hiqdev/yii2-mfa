<?php
declare(strict_types=1);

namespace hiqdev\yii2\mfa\behaviors;

use hiqdev\yii2\mfa\exceptions\IpNotAllowedException;
use hiqdev\yii2\mfa\Module;
use Yii;
use yii\base\ActionFilter;
use yii\web\Response;

class OauthLoginBehavior extends ActionFilter
{
    private bool $isLogined = false;

    public function beforeAction($action)
    {
        $user = Yii::$app->getUser();
        if (!empty($user->identity)) {
            $this->isLogined = true;
            return true;
        }

        $token = Yii::$app->getRequest()->post('access_token', '');
        $identity = $user->identityClass::findIdentityByAccessToken($token);
        if ($identity === null) {
            return $this->refuse(400, 'invalid_token');
        }

        try {
            $this->getMfaModule()->validateIps($identity);
        } catch (IpNotAllowedException) {
            return $this->refuse(403, 'ip_not_allowed');
        }

        $this->getMfaModule()->getTotp()->removeSecret();
        $user->setIdentity($identity);

        return true;
    }

    public function afterAction($action, $result)
    {
        if (!$this->isLogined) {
            Yii::$app->getUser()->setIdentity(null);
            $this->getMfaModule()->getTotp()->removeSecret();
        }

        return parent::afterAction($action, $result);
    }

    private function refuse(int $status, string $error): bool
    {
        $response = Yii::$app->getResponse();
        $response->format = Response::FORMAT_JSON;
        $response->setStatusCode($status);
        $response->data = ['_error' => $error];

        return false;
    }

    private function getMfaModule(): Module
    {
        return Yii::$app->getModule('mfa');
    }
}
