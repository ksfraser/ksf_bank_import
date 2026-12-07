<?php

// Load base parser class
$parserPath = __DIR__ . '/../parser.php';
if (file_exists($parserPath)) {
    include_once($parserPath);
} elseif (file_exists(__DIR__ . '/parser.php')) {
    include_once(__DIR__ . '/parser.php');
}

// Auto-discover all *_parser.php files (FUT-008: parser self-registration)
// Each parser file declares a class extending the abstract `parser` class
// and implements getParserInfo() returning ['name' => ..., 'select' => ..., 'optional' => ...].
$parserFiles = glob(__DIR__ . '/*_parser.php');
if ($parserFiles !== false) {
    foreach ($parserFiles as $parserFile) {
        include_once $parserFile;
    }
}

/**
 * Return the list of available import parsers.
 *
 * Parsers are auto-discovered via glob: every *_parser.php file in this
 * directory is included, and each parser class must implement
 * getParserInfo() returning an array with 'name', 'select', and optionally
 * 'optional' keys.
 *
 * @return array<string,array> Parser id => config (name, select, optional)
 * @BABOK FR-IMP-001, FR-IMP-002 | BR-IMP-001 | UAT-IMP-001
 */
function getParsers()
{
    $classesBefore = get_declared_classes();

    $parserFiles = glob(__DIR__ . '/*_parser.php');
    if ($parserFiles !== false) {
        foreach ($parserFiles as $parserFile) {
            include_once $parserFile;
        }
    }

    $parsers = array();

    $baseClasses = array('parser', 'AbstractQfxParser');
    $classesAfter = get_declared_classes();
    $newClasses = array_diff($classesAfter, $classesBefore);

    foreach ($newClasses as $className) {
        $reflection = new ReflectionClass($className);
        if ($reflection->isAbstract() || $reflection->isInterface()) {
            continue;
        }
        $parent = $reflection->getParentClass();
        $parentName = $parent ? $parent->getName() : false;
        if (!$parentName || !in_array($parentName, $baseClasses, true)) {
            continue;
        }

        $classShortName = $reflection->getShortName();

        // Try getParserInfo() first
        $info = null;
        if (method_exists($className, 'getParserInfo')) {
            $info = $className::getParserInfo();
        }

        if ($info === null || !is_array($info)) {
            $id = strtolower(preg_replace('/_parser$/i', '', $classShortName));
            $name = ucwords(str_replace(array('_', '-'), ' ', $classShortName));
            $info = array(
                'name' => $name,
                'select' => array('bank_account' => 'Select bank account'),
                'optional' => array('bank_account'),
            );
        }

        $parserId = isset($info['id']) ? $info['id'] : strtolower(preg_replace('/_parser$/i', '', $classShortName));
        unset($info['id']);

        $parsers[$parserId] = $info;
    }

    return $parsers;
}

/**
 * Whether a selectable parser field has to be filled before parsing.
 *
 * A field that the parser does not declare for selection is never required.
 * A declared field is required unless the parser lists it under 'optional'.
 *
 * @param string $parserId Parser key from getParsers().
 * @param string $param    Select field name, e.g. 'bank_account'.
 * @return bool
 * @BABOK FR-IMP-001, FR-IMP-002 | BR-IMP-001 | UAT-IMP-001
 */
function parser_field_is_required($parserId, $param)
{
    $parsers = getParsers();
    if (!isset($parsers[$parserId]['select'][$param])) {
        return false;
    }
    return empty($parsers[$parserId]['optional'])
	|| !in_array($param, $parsers[$parserId]['optional'], true);
}

?>
