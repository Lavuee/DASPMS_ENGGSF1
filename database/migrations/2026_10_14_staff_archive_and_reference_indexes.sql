-- SRS 3.2 "Archive Account" (UC13): staff accounts can be archived after they are deactivated.
-- An archived account cannot log in; its name stays on old records.
ALTER TABLE `user`
    ADD COLUMN `archived_at` DATETIME NULL DEFAULT NULL AFTER `is_active`,
    ADD COLUMN `archived_by` INT(11) NULL DEFAULT NULL AFTER `archived_at`;

-- SRS 3.1.a: payment reference numbers are checked for duplicates before saving.
-- Plain indexes for speed (not UNIQUE: older data may already contain duplicates).
ALTER TABLE `payment` ADD INDEX `idx_payment_reference` (`reference_number`);
ALTER TABLE `part_order` ADD INDEX `idx_part_order_gcash_ref` (`gcash_reference`);
