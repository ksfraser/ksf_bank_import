<?php

declare(strict_types=1);

/**
 * Bulk re-import duplicate matching helpers.
 *
 * Candidates are unprocessed staged transactions that are field-identical
 * (except for source statement/file) to an already processed transaction
 * linked to a FrontAccounting journal entry. The screen only reviews and
 * marks candidates when the user explicitly submits the bulk action; it
 * never creates a new JE or posts to GL.
 *
 * @BABOK FR-MATCH-001 | BR-MATCH-001 | UAT-MATCH-001
 */

/**
 * Normalize a transaction field for duplicate comparison.
 *
 * @param string $value
 * @return string
 */
function bulk_match_normalize(string $value): string
{
    return trim(strtoupper((string) $value));
}

/**
 * Score how strongly a candidate matches an already-linked original.
 *
 * @param array $candidate Staged transaction row.
 * @param array $master Processed staged transaction row linked to a JE.
 * @return int Score out of 100.
 */
function bulk_match_score(array $candidate, array $master): int
{
    $score = 0;
    $score += bulk_match_field_points($candidate, $master, 'acctid', 20);
    $score += bulk_match_field_points($candidate, $master, 'fitid', 20);
    $score += bulk_match_field_points($candidate, $master, 'merchant', 15);
    $score += bulk_match_field_points($candidate, $master, 'category', 10);
    $score += bulk_match_field_points($candidate, $master, 'checknumber', 10);
    $score += bulk_match_field_points($candidate, $master, 'transactionTitle', 15);
    $score += bulk_match_field_points($candidate, $master, 'memo', 10);

    return max(0, min(100, $score));
}

/**
 * Score one normalized field pair. Both missing scores 0: absence is not
 * proof of identity.
 *
 * @param array $a
 * @param array $b
 * @param string $field
 * @param int $points
 * @return int
 */
function bulk_match_field_points(array $a, array $b, string $field, int $points): int
{
    $va = bulk_match_normalize($a[$field] ?? '');
    $vb = bulk_match_normalize($b[$field] ?? '');

    if ($va === '' && $vb === '') {
        return 0;
    }

    return $va === $vb ? $points : 0;
}
