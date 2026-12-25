<?php
declare(strict_types=1);

// Local test bootstrap: PSR-4 autoload for the module plus empty stubs of Magento classes (only when missing).

namespace Furman\CouponMessage\Test;

spl_autoload_register(static function (string $class): void {
    $prefix = 'Furman\\CouponMessage\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }
    $file = dirname(__DIR__) . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

// Namespaced __() wins over any global helper (e.g. Laravel's) for unqualified calls in the module.
namespace Furman\CouponMessage\Model;

if (!function_exists(__NAMESPACE__ . '\\__')) {
    function __(string $text, ...$args): string
    {
        foreach ($args as $i => $arg) {
            $text = str_replace('%' . ($i + 1), (string) $arg, $text);
        }

        return $text;
    }
}

namespace Furman\CouponMessage\Plugin;

if (!function_exists(__NAMESPACE__ . '\\__')) {
    function __(string $text, ...$args): string
    {
        return \Furman\CouponMessage\Model\__($text, ...$args);
    }
}

namespace Magento\Framework\Data;

if (!interface_exists(OptionSourceInterface::class)) {
    interface OptionSourceInterface
    {
        public function toOptionArray();
    }
}

namespace Magento\Framework\App\Config;

if (!interface_exists(ScopeConfigInterface::class)) {
    interface ScopeConfigInterface
    {
        public function getValue($path, $scopeType = 'default', $scopeCode = null);

        public function isSetFlag($path, $scopeType = 'default', $scopeCode = null);
    }
}

namespace Magento\Store\Model;

if (!interface_exists(ScopeInterface::class)) {
    interface ScopeInterface
    {
        public const SCOPE_STORE = 'store';
    }
}

if (!class_exists(Store::class)) {
    class Store
    {
        public function getId()
        {
            return null;
        }

        public function getWebsiteId()
        {
            return null;
        }
    }
}

if (!interface_exists(StoreManagerInterface::class)) {
    interface StoreManagerInterface
    {
        public function getStore($storeId = null);
    }
}

namespace Magento\Framework\App;

if (!interface_exists(RequestInterface::class)) {
    interface RequestInterface
    {
        public function getParam($key, $defaultValue = null);
    }
}

namespace Magento\Framework\Message;

if (!interface_exists(MessageInterface::class)) {
    interface MessageInterface
    {
        public const TYPE_ERROR = 'error';
        public const TYPE_NOTICE = 'notice';

        public function getType();

        public function getText();

        public function getIsSticky();
    }
}

if (!class_exists(Collection::class)) {
    class Collection
    {
        private $items = [];

        public function addMessage(MessageInterface $message)
        {
            $this->items[] = $message;

            return $this;
        }

        public function getItems()
        {
            return $this->items;
        }

        public function clear()
        {
            // Like core: sticky messages survive clear().
            $this->items = array_values(array_filter(
                $this->items,
                static fn ($item) => (bool) $item->getIsSticky()
            ));

            return $this;
        }
    }
}

if (!interface_exists(ManagerInterface::class)) {
    interface ManagerInterface
    {
        public function getMessages($clear = false, $group = null);

        public function addErrorMessage($message, $group = null);

        public function addWarningMessage($message, $group = null);

        public function addNoticeMessage($message, $group = null);

        public function addSuccessMessage($message, $group = null);
    }
}

namespace Magento\Quote\Model;

if (!class_exists(Quote::class)) {
    class Quote
    {
        public function getCouponCode()
        {
            return null;
        }

        public function getCustomerGroupId()
        {
            return null;
        }

        public function getCustomerId()
        {
            return null;
        }

        public function getItemsCount()
        {
            return null;
        }

        public function getStoreId()
        {
            return null;
        }
    }
}

namespace Magento\Quote\Api;

if (!interface_exists(CartRepositoryInterface::class)) {
    interface CartRepositoryInterface
    {
        public function getActive($cartId, array $sharedStoreIds = []);
    }
}

if (!interface_exists(CouponManagementInterface::class)) {
    interface CouponManagementInterface
    {
        public function set($cartId, $couponCode);
    }
}

namespace Magento\Framework;

if (!class_exists(Phrase::class)) {
    class Phrase
    {
        private $text;

        public function __construct($text, array $arguments = [])
        {
            $this->text = (string) $text;
        }

        public function __toString()
        {
            return $this->text;
        }
    }
}

namespace Magento\Framework\Exception;

if (!class_exists(NoSuchEntityException::class)) {
    class NoSuchEntityException extends \Exception
    {
        private string $rawMessage;

        public function __construct(?\Magento\Framework\Phrase $phrase = null, ?\Exception $cause = null, $code = 0)
        {
            $this->rawMessage = (string) $phrase;
            parent::__construct($this->rawMessage, (int) $code, $cause);
        }

        public function getRawMessage(): string
        {
            return $this->rawMessage;
        }
    }
}

namespace Magento\Checkout\Model;

if (!class_exists(Cart::class)) {
    class Cart
    {
        public function getQuote()
        {
            return null;
        }
    }
}

namespace Magento\Checkout\Controller\Cart;

if (!class_exists(CouponPost::class)) {
    class CouponPost
    {
    }
}

namespace Monolog;

if (!class_exists(Logger::class)) {
    class Logger
    {
        public function debug($message, array $context = [])
        {
        }

        public function error($message, array $context = [])
        {
        }
    }
}

namespace Magento\Framework\Stdlib\DateTime;

if (!interface_exists(TimezoneInterface::class)) {
    interface TimezoneInterface
    {
        public function date();
    }
}

namespace Magento\Framework;

if (!class_exists(Escaper::class)) {
    class Escaper
    {
        public function escapeHtml($data, $allowedTags = null)
        {
            return htmlspecialchars((string) $data, ENT_QUOTES, 'UTF-8', false);
        }
    }
}

if (!class_exists(DataObject::class)) {
    class DataObject
    {
        public function getCouponId()
        {
            return null;
        }

        public function getTimesUsed()
        {
            return null;
        }
    }
}

if (!class_exists(DataObjectFactory::class)) {
    class DataObjectFactory
    {
        public function create()
        {
            return new DataObject();
        }
    }
}

namespace Magento\SalesRule\Model;

if (!class_exists(Coupon::class)) {
    class Coupon
    {
        public function loadByCode($code)
        {
            return $this;
        }

        public function getId()
        {
            return null;
        }

        public function getRuleId()
        {
            return null;
        }

        public function getUsageLimit()
        {
            return null;
        }

        public function getTimesUsed()
        {
            return null;
        }

        public function getUsagePerCustomer()
        {
            return null;
        }

        public function getType()
        {
            return null;
        }
    }
}

if (!class_exists(CouponFactory::class)) {
    class CouponFactory
    {
        public function create()
        {
            return new Coupon();
        }
    }
}

if (!class_exists(Rule::class)) {
    class Rule
    {
        public const COUPON_TYPE_NO_COUPON = 1;

        public function load($id)
        {
            return $this;
        }

        public function getId()
        {
            return null;
        }

        public function getCouponType()
        {
            return null;
        }

        public function getWebsiteIds()
        {
            return [];
        }

        public function getCustomerGroupIds()
        {
            return [];
        }

        public function getIsActive()
        {
            return null;
        }

        public function getFromDate()
        {
            return null;
        }

        public function getToDate()
        {
            return null;
        }

        public function getUsesPerCustomer()
        {
            return null;
        }

        public function getUseAutoGeneration()
        {
            return null;
        }
    }
}

if (!class_exists(RuleFactory::class)) {
    class RuleFactory
    {
        public function create()
        {
            return new Rule();
        }
    }
}

namespace Magento\SalesRule\Model\Rule;

if (!class_exists(Customer::class)) {
    class Customer
    {
        public function loadByCustomerRule($customerId, $ruleId)
        {
            return $this;
        }

        public function getId()
        {
            return null;
        }

        public function getTimesUsed()
        {
            return null;
        }
    }
}

if (!class_exists(CustomerFactory::class)) {
    class CustomerFactory
    {
        public function create()
        {
            return new Customer();
        }
    }
}

namespace Magento\SalesRule\Model\ResourceModel\Coupon;

if (!class_exists(Usage::class)) {
    class Usage
    {
        public function loadByCustomerCoupon($object, $customerId, $couponId)
        {
            return $this;
        }
    }
}

if (!class_exists(UsageFactory::class)) {
    class UsageFactory
    {
        public function create()
        {
            return new Usage();
        }
    }
}
