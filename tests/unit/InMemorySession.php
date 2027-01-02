<?php
declare(strict_types=1);

namespace hiqdev\yii2\mfa\tests\unit;

use yii\web\Session;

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
