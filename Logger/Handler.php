<?php
/**
 * Furman_CouponMessage
 */
declare(strict_types=1);

namespace Furman\CouponMessage\Logger;

use Magento\Framework\Logger\Handler\Base;
use Monolog\Logger as MonologLogger;

class Handler extends Base
{
    /**
     * @var int
     */
    protected $loggerType = MonologLogger::DEBUG;

    /**
     * @var string
     */
    protected $fileName = '/var/log/furman_couponmessage.log';
}
