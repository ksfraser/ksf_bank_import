-- Migration: Add category column to bi_partners_data for per-partner category scoring
-- Date: 2026-12-06
-- Purpose: Enable per-partner category occurrence tracking for intelligent
--          categorization suggestions (FUT-006)

-- Add category column to track which category a user most often assigns
-- to a partner keyword
ALTER TABLE `0_bi_partners_data`
    ADD COLUMN `category` VARCHAR(100) DEFAULT NULL AFTER `occurrence_count`;

-- Drop old unique key that doesn't include category, then recreate with category
-- so that same keyword with different categories are stored as separate rows
ALTER TABLE `0_bi_partners_data` DROP INDEX `idx_partner_keyword`;

ALTER TABLE `0_bi_partners_data`
    ADD CONSTRAINT `idx_partner_keyword_category` UNIQUE(`partner_id`, `partner_detail_id`, `partner_type`, `data`, `category`);

-- Add index for faster category-based lookups
ALTER TABLE `0_bi_partners_data`
    ADD INDEX `idx_partner_category` (`partner_id`, `partner_type`, `category`);
