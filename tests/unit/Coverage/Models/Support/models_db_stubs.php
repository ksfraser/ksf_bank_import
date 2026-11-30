<?php

declare(strict_types=1);

namespace Models;

if (!function_exists('Models\\db_query')) {
    function db_query($sql, $params = null)
    {
        $GLOBALS['models_last_query'] = [$sql, $params];
        return 'models-result';
    }
}
