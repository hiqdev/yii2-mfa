<?php
declare(strict_types=1);

namespace hiqdev\yii2\mfa\behaviors;

use yii\base\ActionFilter;
use yii\web\Request;
use yii\web\Response;
use yii\web\User;

/**
 * Lets the API commands act for the owner of an access token, for this request only: the identity
 * is not stored in the session and the second factor is not marked as passed.
 */
class OauthLoginBehavior extends ActionFilter
{
    private bool $isLogined = false;

    private User $user;
    private Request $request;

    public function __construct(
        User $user,
        Request $request,
        $config = []
    ) {
        parent::__construct($config);

        $this->user = $user;
        $this->request = $request;
    }

    public function beforeAction($action)
    {
        if (!empty($this->user->identity)) {
            $this->isLogined = true;
            return true;
        }

        $token = $this->request->post('access_token', '');
        $identity = $this->user->identityClass::findIdentityByAccessToken($token);
        if ($identity === null) {
            // the response the application sends, not a fresh instance from the container;
            // the content negotiation of the controller has not run yet
            $response = \Yii::$app->getResponse();
            $response->format = Response::FORMAT_JSON;
            $response->setStatusCode(400);
            $response->data = ['_error' => 'invalid_token'];
            return false;
        }

        $this->user->setIdentity($identity);

        return true;
    }

    public function afterAction($action, $result)
    {
        if (!$this->isLogined) {
            $this->user->setIdentity(null);
        }

        return parent::afterAction($action, $result);
    }
}
