<?php
/**
 * Furman_CouponMessage
 */
declare(strict_types=1);

namespace Furman\CouponMessage\Test\Unit;

use PHPUnit\Framework\TestCase;

class I18nTest extends TestCase
{
    private const LOCALES = ['en_US', 'en_GB', 'pl_PL', 'de_DE'];

    private const DEFAULT_MESSAGE_CONSTANTS = [
        'DEFAULT_NOT_APPLICABLE',
        'DEFAULT_EXPIRED',
        'DEFAULT_USED_UP',
    ];

    private string $moduleDir;

    protected function setUp(): void
    {
        $this->moduleDir = dirname(__DIR__, 2);
    }

    /**
     * The four CSV files contain the same set of keys.
     */
    public function testAllFourCsvFilesHaveIdenticalKeySets(): void
    {
        $reference = $this->csvKeys('en_US');
        foreach (self::LOCALES as $locale) {
            $this->assertSame($reference, $this->csvKeys($locale), "Key set differs in $locale");
        }
    }

    /**
     * No CSV row has an empty key or an empty translation.
     */
    public function testNoEmptyKeysOrTranslationsInCsvFiles(): void
    {
        foreach (self::LOCALES as $locale) {
            foreach ($this->csvRows($locale) as $row) {
                $this->assertCount(2, $row, "Row must have key and translation in $locale");
                $this->assertNotSame('', trim($row[0]), "Empty key in $locale");
                $this->assertNotSame('', trim($row[1]), "Empty translation for '{$row[0]}' in $locale");
            }
        }
    }

    /**
     * Every <label> and <comment> in system.xml is a CSV key.
     */
    public function testEveryLabelAndCommentInSystemXmlIsKey(): void
    {
        $xml = simplexml_load_file($this->moduleDir . '/etc/adminhtml/system.xml');
        $this->assertNotFalse($xml);
        $nodes = $xml->xpath('//label | //comment');
        $this->assertNotEmpty($nodes);
        foreach ($nodes as $node) {
            $text = trim((string) $node);
            $this->assertTrue(in_array($text, $this->csvKeys('en_US'), true), "Not a CSV key: $text");
        }
    }

    /**
     * The ACL resource title in acl.xml is a CSV key.
     */
    public function testAclTitleIsKey(): void
    {
        $xml = simplexml_load_file($this->moduleDir . '/etc/acl.xml');
        $this->assertNotFalse($xml);
        $nodes = $xml->xpath('//resource[@title]');
        $this->assertNotEmpty($nodes);
        foreach ($nodes as $node) {
            $title = (string) $node['title'];
            $this->assertTrue(in_array($title, $this->csvKeys('en_US'), true), "ACL title not a CSV key: $title");
        }
    }

    /**
     * Every MessageType option label is a CSV key.
     */
    public function testMessageTypeLabelsAreKeys(): void
    {
        $source = file_get_contents($this->moduleDir . '/Model/Config/Source/MessageType.php');
        $this->assertNotFalse($source);
        preg_match_all('#__\(\'([^\']+)\'\)#', $source, $matches);
        $this->assertCount(4, $matches[1]);
        foreach ($matches[1] as $label) {
            $this->assertTrue(in_array($label, $this->csvKeys('en_US'), true), "MessageType label not a CSV key: $label");
        }
    }

    /**
     * The three default messages in MessageResolver are CSV keys.
     */
    public function testDefaultMessagesAreKeys(): void
    {
        $resolver = new \ReflectionClass(\Furman\CouponMessage\Model\MessageResolver::class);
        foreach (self::DEFAULT_MESSAGE_CONSTANTS as $constant) {
            $message = $resolver->getConstant($constant);
            $this->assertIsString($message, "Missing constant $constant");
            $this->assertTrue(in_array($message, $this->csvKeys('en_US'), true), "Default message not a CSV key: $message");
        }
    }

    /**
     * @return array<int, array<int, string>>
     */
    private function csvRows(string $locale): array
    {
        $path = $this->moduleDir . '/i18n/' . $locale . '.csv';
        $this->assertFileExists($path);
        $rows = [];
        foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            $rows[] = str_getcsv($line, ',', '"', '');
        }
        return $rows;
    }

    /**
     * @return array<int, string>
     */
    private function csvKeys(string $locale): array
    {
        $keys = array_map(static fn (array $row): string => $row[0] ?? '', $this->csvRows($locale));
        sort($keys);
        return $keys;
    }
}
