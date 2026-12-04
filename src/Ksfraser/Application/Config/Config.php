<?php

namespace Ksfraser\Application\Config;

/**
 * @BABOK FR-LOG-001, FR-IMP-007 | BR-LOG-001 | UAT-LOG-001
 */
class Config
{
    private $settings;
    private static $instance = null;

//TODO:  Figure out how to add an array of params and merge them together!
//	Because this is a static instance, may not be able to add to it!
    /**
 * @BABOK FR-LOG-001, FR-IMP-007 | BR-LOG-001 | UAT-LOG-001
     */
    private function __construct()
    {
        $this->settings = [
            'db' => [
                'host' => getenv('DB_HOST') ?: 'localhost',
                'name' => getenv('DB_NAME') ?: 'test_db',
                'user' => getenv('DB_USER') ?: 'test_user',
                'pass' => getenv('DB_PASS') ?: 'test_pass'
            ],
            'logging' => [
                'enabled' => true,
                'path' => __DIR__ . '/../../../../logs'
            ],
            'keyword_weights' => [
                'fields' => [
                    'merchant' => 2.0,
                    'category' => 1.5,
                    'memo' => 1.0,
                    'account' => 1.0,
                    'title' => 1.0,
                    'default' => 1.0,
                ],
                'positions' => [
                    0 => 2.0,
                    1 => 1.5,
                    'default' => 1.0,
                ],
            ],
        ];
    }

    /**
 * @BABOK FR-LOG-001, FR-IMP-007 | BR-LOG-001 | UAT-LOG-001
     */
    public static function getInstance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
 * @BABOK FR-LOG-001, FR-IMP-007 | BR-LOG-001 | UAT-LOG-001
     */
    public static function setInstance(?self $instance): void
    {
        self::$instance = $instance;
    }

    /**
 * @BABOK FR-LOG-001, FR-IMP-007 | BR-LOG-001 | UAT-LOG-001
     */
    public static function resetInstance(): void
    {
        self::$instance = null;
    }

    /**
 * @BABOK FR-LOG-001, FR-IMP-007 | BR-LOG-001 | UAT-LOG-001
     */
    public function get(string $key, $default = null)
    {
        $parts = explode('.', $key);
        $value = $this->settings;

        foreach ($parts as $part) {
            if (!isset($value[$part])) {
                return $default;
            }
            $value = $value[$part];
        }

        return $value;
    }

    /**
 * @BABOK FR-LOG-001, FR-IMP-007 | BR-LOG-001 | UAT-LOG-001
     */
    public function set(string $key, $value): void
    {
        $parts = explode('.', $key);
        $settings = &$this->settings;

        while (count($parts) > 1) {
            $part = array_shift($parts);
            if (!isset($settings[$part]) || !is_array($settings[$part])) {
                $settings[$part] = [];
            }
            $settings = &$settings[$part];
        }

        $settings[array_shift($parts)] = $value;
    }
}
