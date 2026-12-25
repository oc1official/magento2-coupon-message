<?php
/**
 * Furman_CouponMessage
 *
 * Tells apart "invalid code" from "valid code, but the cart does not meet its conditions".
 */
declare(strict_types=1);

\Magento\Framework\Component\ComponentRegistrar::register(
    \Magento\Framework\Component\ComponentRegistrar::MODULE,
    'Furman_CouponMessage',
    __DIR__
);
