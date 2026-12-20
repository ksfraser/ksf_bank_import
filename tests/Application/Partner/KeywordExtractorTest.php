<?php

namespace Ksfraser\FaBankImport\Tests\Application\Partner;

use PHPUnit\Framework\TestCase;
use Ksfraser\FaBankImport\Application\Partner\KeywordExtractor;
use Ksfraser\FaBankImport\Application\Partner\Keyword;

/**
 * Unit tests for KeywordExtractor service
 * 
 * Tests keyword extraction, phrase recognition, and stopword filtering
 * This service is used by both partner search and data builder
 * 
 * @author Kevin Fraser
 * @since 2.1.0
 */
class KeywordExtractorTest extends TestCase
{
    private KeywordExtractor $extractor;
    
    protected function setUp(): void
    {
        $this->extractor = new KeywordExtractor();
    }

    /**
     * Helper: extract words from Keyword[] as a simple string list.
     *
     * @return string[]
     */
    private function words(array $keywords): array
    {
        $result = [];
        foreach ($keywords as $kw) {
            $result[] = $kw->word;
        }
        return $result;
    }

    /**
     * Test extract basic keywords from text
     */
    public function test_extract_basic_keywords(): void
    {
        $keywords = $this->extractor->extract('Credit Card Payment from Bank');
        
        $this->assertContains('Credit', $this->words($keywords));
        $this->assertContains('Card', $this->words($keywords));
        $this->assertContains('Payment', $this->words($keywords));
        $this->assertContains('Bank', $this->words($keywords));
    }
    
    /**
     * Test extract recognizes known phrases
     */
    public function test_extract_recognizes_known_phrases(): void
    {
        $keywords = $this->extractor->extract('Pre-Auth Debit; Credit Card from Bank of Montreal');
        
        // Should recognize "Pre-Auth" and "Credit Card" as phrases
        $this->assertContains('Pre-Auth', $this->words($keywords));
        $this->assertContains('Credit Card', $this->words($keywords));
    }
    
    /**
     * Test extract removes stopwords
     */
    public function test_extract_removes_stopwords(): void
    {
        $keywords = $this->extractor->extract('Transaction from the bank on the account');
        
        // Stopwords should be removed
        $this->assertNotContains('from', $this->words($keywords));
        $this->assertNotContains('the', $this->words($keywords));
        $this->assertNotContains('on', $this->words($keywords));
        $this->assertNotContains('a', $this->words($keywords));
    }
    
    /**
     * Test extract filters short words
     */
    public function test_extract_filters_short_words(): void
    {
        $keywords = $this->extractor->extract('Go to the Store now for your items');
        
        // Single and double-char words should be filtered
        foreach ($keywords as $keyword) {
            $this->assertGreaterThanOrEqual(3, strlen($keyword->word));
        }
    }
    
    /**
     * Test extract case-insensitive for stopwords but preserves case for keywords
     */
    public function test_extract_case_insensitive_stopwords(): void
    {
        $keywords = $this->extractor->extract('THE BANK FROM MONTREAL');
        
        // Stopwords should be filtered even if uppercase
        $this->assertNotContains('THE', $this->words($keywords));
        $this->assertNotContains('FROM', $this->words($keywords));
        
        // Content words should be kept
        $this->assertContains('BANK', $this->words($keywords));
        $this->assertContains('MONTREAL', $this->words($keywords));
    }
    
    /**
     * Test extract handles special characters
     */
    public function test_extract_handles_special_characters(): void
    {
        $keywords = $this->extractor->extract('E-Transfer #123; Pre-Auth (Debit) $50.00');
        
        // Should recognize E-Transfer and Pre-Auth as valid keywords
        $this->assertContains('E-Transfer', $this->words($keywords));
        $this->assertContains('Pre-Auth', $this->words($keywords));
    }
    
    /**
     * Test extract returns consistent results
     */
    public function test_extract_returns_consistent_results(): void
    {
        $text = 'Pre-Auth Debit; Bank of Montreal; Credit Card';
        $keywords1 = $this->extractor->extract($text);
        $keywords2 = $this->extractor->extract($text);
        
        $this->assertEquals($keywords1, $keywords2);
    }
    
    /**
     * Test extract recognizes all known phrases
     */
    public function test_extract_recognizes_all_known_phrases(): void
    {
        $phrases = ['Pre-Auth', 'Credit Card', 'Debit Card', 'E-Transfer', 'Wire Transfer', 'Square Up', 'Group Benefit'];
        
        foreach ($phrases as $phrase) {
            $keywords = $this->extractor->extract("Transaction: {$phrase}");
            $this->assertContains($phrase, $this->words($keywords), "Failed to recognize phrase: {$phrase}");
        }
    }
    
    /**
     * Test extract with real transaction description
     */
    public function test_extract_real_transaction_example(): void
    {
        $description = '70;GROUP BENEFIT;Insurance Premium for 2025;Your Company Inc;PAD';
        $keywords = $this->extractor->extract($description);
        
        // Should extract meaningful keywords
        $this->assertNotEmpty($keywords);
        $this->assertContains('GROUP', $this->words($keywords));
        $this->assertContains('Insurance', $this->words($keywords));
    }
    
    /**
     * Test extract with empty string
     */
    public function test_extract_empty_string(): void
    {
        $keywords = $this->extractor->extract('');
        
        $this->assertIsArray($keywords);
        $this->assertEmpty($keywords);
    }
    
    /**
     * Test extract with only stopwords
     */
    public function test_extract_only_stopwords(): void
    {
        $keywords = $this->extractor->extract('the from and or');
        
        // All should be filtered as stopwords
        $this->assertEmpty($keywords);
    }

    /**
     * Test extract accepts a field parameter and tags keywords with it
     */
    public function test_extract_tags_keywords_with_field(): void
    {
        $keywords = $this->extractor->extract('Credit Card Payment', 'merchant');
        
        $this->assertNotEmpty($keywords);
        foreach ($keywords as $kw) {
            $this->assertSame('merchant', $kw->field);
            $this->assertInstanceOf(Keyword::class, $kw);
        }
    }

    /**
     * Test extract assigns position based on word index
     */
    public function test_extract_assigns_position(): void
    {
        $keywords = $this->extractor->extract('First Second Third');
        
        $this->assertSame(0, $keywords[0]->position);
        $this->assertSame(1, $keywords[1]->position);
        $this->assertSame(2, $keywords[2]->position);
        $this->assertSame('First', $keywords[0]->word);
        $this->assertSame('Second', $keywords[1]->word);
        $this->assertSame('Third', $keywords[2]->word);
    }

    /**
     * Test extract with null field defaults field to null
     */
    public function test_extract_null_field_defaults(): void
    {
        $keywords = $this->extractor->extract('Credit Card Payment');
        
        $this->assertNotEmpty($keywords);
        foreach ($keywords as $kw) {
            $this->assertNull($kw->field);
        }
    }
}
