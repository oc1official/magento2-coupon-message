<?php
/**
 * Furman_CouponMessage
 */
declare(strict_types=1);

namespace Furman\CouponMessage\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

class MessageType implements OptionSourceInterface
{
    public const TYPE_NOTICE = 'notice';
    public const TYPE_WARNING = 'warning';
    public const TYPE_ERROR = 'error';
    public const TYPE_SUCCESS = 'success';

    /**
     * @return array<int, array<string, mixed>>
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => self::TYPE_NOTICE, 'label' => __('Notice (yellow)')],
            ['value' => self::TYPE_WARNING, 'label' => __('Warning (orange)')],
            ['value' => self::TYPE_ERROR, 'label' => __('Error (red)')],
            ['value' => self::TYPE_SUCCESS, 'label' => __('Success (green)')],
        ];
    }
}
