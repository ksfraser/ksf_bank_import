<?php

namespace Ksfraser\FaBankImport\Application\Partner;

/**
 * @BABOK FR-VAL-004 | BR-VAL-004 | UAT-VAL-006

 * Keyword Extractor Service
 * 
 * Extracts meaningful keywords from transaction descriptions.
 * Used by both partner search and data builder.
 * Provides consistent keyword extraction across the application.
 * 
 * @author Kevin Fraser
 * @since 2.1.0
 */
class KeywordExtractor
{
    /**
     * Multi-word phrases that should be recognized as atomic units
     */
    private const KNOWN_PHRASES = [
        'Pre-Auth',
        'Credit Card',
        'Debit Card',
        'Bank Transfer',
        'E-Transfer',
        'Wire Transfer',
        'Square Up',
        'Group Benefit',
        'Interest Paid',
        'Interest Earned',
        'Bank of Montreal',
        'Royal Bank',
        'Toronto Dominion',
    ];
    
    /**
     * Common English stopwords to filter out
     */
    private const STOPWORDS = [
        'the', 'a', 'an', 'and', 'or', 'but', 'in', 'on', 'at', 'to', 'for',
        'of', 'with', 'by', 'from', 'is', 'was', 'are', 'be', 'been', 'being',
        'have', 'has', 'had', 'do', 'does', 'did', 'will', 'would', 'should',
        'could', 'may', 'might', 'can', 'as', 'if', 'than', 'then', 'that',
        'this', 'these', 'those', 'i', 'you', 'he', 'she', 'it', 'we', 'they'
    ];
    
    /**
     * Minimum length for a keyword to be included (after filtering)
     */
    private const MIN_KEYWORD_LENGTH = 3;
    
    /**
     * @BABOK FR-VAL-004 | BR-VAL-004 | UAT-VAL-006
     * Extract keywords from transaction description
     * 
     * Process:
     * 1. Extract known phrases (multi-word patterns)
     * 2. Split text into words with position tracking
     * 3. Remove punctuation and filter stopwords
     * 4. Remove short words (< 3 chars)
     * 5. Return deduplicated Keyword[] with field and position metadata
     * 
     * @param string $text    Transaction description to extract from
     * @param string|null $field Source field name (merchant, category, memo, ...)
     * @return Keyword[] Array of extracted Keyword objects (deduplicated)
     */
    public function extract(string $text, $field = null): array
    {
        if (empty(trim($text))) {
            return [];
        }

        $keywords = [];

        // Step 1: Extract known phrases (track position of first word)
        $wordList = preg_split('/[\s,;:()]+/', $text, -1, PREG_SPLIT_NO_EMPTY);
        foreach (self::KNOWN_PHRASES as $phrase) {
            if (stripos($text, $phrase) !== false) {
                // Find the position of the phrase's first word in the word list
                $phraseWords = preg_split('/[\s]+/', $phrase, -1, PREG_SPLIT_NO_EMPTY);
                $firstWord = strtolower(preg_replace('/[^\w-]/u', '', $phraseWords[0]));
                $position = null;
                foreach ($wordList as $idx => $w) {
                    if (strtolower(preg_replace('/[^\w-]/u', '', $w)) === $firstWord) {
                        $position = $idx;
                        break;
                    }
                }
                $clean = preg_replace('/[^\w\s-]/u', '', $phrase);
                if (strlen($clean) >= self::MIN_KEYWORD_LENGTH
                    && !in_array(strtolower($clean), self::STOPWORDS, true)) {
                    $keywords[$clean] = new Keyword($clean, $field, $position);
                }
            }
        }

        // Step 2: Split text into words and process each with position
        if (!$wordList) {
            return array_values($keywords);
        }

        foreach ($wordList as $position => $word) {
            // Remove punctuation and normalize
            $clean = preg_replace('/[^\w-]/u', '', $word);

            // Skip if too short
            if (strlen($clean) < self::MIN_KEYWORD_LENGTH) {
                continue;
            }

            // Skip stopwords (case-insensitive)
            if (in_array(strtolower($clean), self::STOPWORDS, true)) {
                continue;
            }

            // Add to keywords (using array key to deduplicate by word)
            if (!isset($keywords[$clean])) {
                $keywords[$clean] = new Keyword($clean, $field, $position);
            }
        }

        // Return deduped list
        return array_values($keywords);
    }
    
    /**
 * @BABOK FR-VAL-004 | BR-VAL-004 | UAT-VAL-006
     * Get list of known phrases (for configuration)
     */
    public function knownPhrases(): array
    {
        return self::KNOWN_PHRASES;
    }
    
    /**
 * @BABOK FR-VAL-004 | BR-VAL-004 | UAT-VAL-006
     * Get list of stopwords (for configuration)
     */
    public function stopwords(): array
    {
        return self::STOPWORDS;
    }
}
