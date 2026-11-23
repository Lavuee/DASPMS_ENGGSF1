-- =====================================================================
-- Store text as plain text (2026-11-24)
--
-- The models used to run htmlspecialchars() before saving, and the pages escape
-- again when showing, so "Tom & Jerry's" appeared as "Tom &amp; Jerry&#039;s" and
-- every re-save added another layer ("&amp;amp;"). The models now save plain text;
-- this turns already-saved values back into plain text.
--
-- Safe to run more than once. The block runs 3 times so values that were saved
-- two or three times (&amp;amp;...) are fully restored.
--   mysql -u root daspms < database/migrations/2026_11_24_plain_text_storage.sql
-- =====================================================================

-- Pass 1
UPDATE `user` SET
    `first_name` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`first_name`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&'),
    `middle_name` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`middle_name`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&'),
    `last_name` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`last_name`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&'),
    `username` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`username`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&')
WHERE `first_name` LIKE '%&%;%' OR `middle_name` LIKE '%&%;%' OR `last_name` LIKE '%&%;%' OR `username` LIKE '%&%;%';

UPDATE `customer` SET
    `first_name` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`first_name`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&'),
    `middle_name` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`middle_name`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&'),
    `last_name` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`last_name`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&'),
    `contact_number` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`contact_number`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&'),
    `address` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`address`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&')
WHERE `first_name` LIKE '%&%;%' OR `middle_name` LIKE '%&%;%' OR `last_name` LIKE '%&%;%' OR `contact_number` LIKE '%&%;%' OR `address` LIKE '%&%;%';

UPDATE `vehicle` SET
    `plate_number` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`plate_number`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&'),
    `make` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`make`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&'),
    `model` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`model`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&'),
    `color` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`color`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&'),
    `notes` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`notes`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&')
WHERE `plate_number` LIKE '%&%;%' OR `make` LIKE '%&%;%' OR `model` LIKE '%&%;%' OR `color` LIKE '%&%;%' OR `notes` LIKE '%&%;%';

UPDATE `job_order` SET
    `description` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`description`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&'),
    `cancellation_reason` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`cancellation_reason`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&')
WHERE `description` LIKE '%&%;%' OR `cancellation_reason` LIKE '%&%;%';

UPDATE `job_order_part` SET
    `notes` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`notes`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&')
WHERE `notes` LIKE '%&%;%';

UPDATE `job_order_service` SET
    `notes` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`notes`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&')
WHERE `notes` LIKE '%&%;%';

UPDATE `part_order` SET
    `pickup_notes` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`pickup_notes`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&'),
    `gcash_reference` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`gcash_reference`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&'),
    `payment_notes` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`payment_notes`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&'),
    `cancellation_reason` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`cancellation_reason`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&')
WHERE `pickup_notes` LIKE '%&%;%' OR `gcash_reference` LIKE '%&%;%' OR `payment_notes` LIKE '%&%;%' OR `cancellation_reason` LIKE '%&%;%';

UPDATE `payment` SET
    `reference_number` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`reference_number`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&'),
    `notes` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`notes`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&')
WHERE `reference_number` LIKE '%&%;%' OR `notes` LIKE '%&%;%';

UPDATE `pos_transaction` SET
    `walkin_customer_name` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`walkin_customer_name`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&'),
    `walkin_contact_number` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`walkin_contact_number`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&'),
    `walkin_address` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`walkin_address`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&'),
    `reference_number` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`reference_number`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&'),
    `void_reason` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`void_reason`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&')
WHERE `walkin_customer_name` LIKE '%&%;%' OR `walkin_contact_number` LIKE '%&%;%' OR `walkin_address` LIKE '%&%;%' OR `reference_number` LIKE '%&%;%' OR `void_reason` LIKE '%&%;%';

UPDATE `service_request` SET
    `concern_description` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`concern_description`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&'),
    `rejection_reason` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`rejection_reason`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&')
WHERE `concern_description` LIKE '%&%;%' OR `rejection_reason` LIKE '%&%;%';

-- Pass 2
UPDATE `user` SET
    `first_name` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`first_name`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&'),
    `middle_name` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`middle_name`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&'),
    `last_name` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`last_name`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&'),
    `username` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`username`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&')
WHERE `first_name` LIKE '%&%;%' OR `middle_name` LIKE '%&%;%' OR `last_name` LIKE '%&%;%' OR `username` LIKE '%&%;%';

UPDATE `customer` SET
    `first_name` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`first_name`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&'),
    `middle_name` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`middle_name`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&'),
    `last_name` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`last_name`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&'),
    `contact_number` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`contact_number`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&'),
    `address` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`address`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&')
WHERE `first_name` LIKE '%&%;%' OR `middle_name` LIKE '%&%;%' OR `last_name` LIKE '%&%;%' OR `contact_number` LIKE '%&%;%' OR `address` LIKE '%&%;%';

UPDATE `vehicle` SET
    `plate_number` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`plate_number`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&'),
    `make` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`make`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&'),
    `model` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`model`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&'),
    `color` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`color`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&'),
    `notes` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`notes`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&')
WHERE `plate_number` LIKE '%&%;%' OR `make` LIKE '%&%;%' OR `model` LIKE '%&%;%' OR `color` LIKE '%&%;%' OR `notes` LIKE '%&%;%';

UPDATE `job_order` SET
    `description` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`description`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&'),
    `cancellation_reason` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`cancellation_reason`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&')
WHERE `description` LIKE '%&%;%' OR `cancellation_reason` LIKE '%&%;%';

UPDATE `job_order_part` SET
    `notes` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`notes`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&')
WHERE `notes` LIKE '%&%;%';

UPDATE `job_order_service` SET
    `notes` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`notes`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&')
WHERE `notes` LIKE '%&%;%';

UPDATE `part_order` SET
    `pickup_notes` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`pickup_notes`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&'),
    `gcash_reference` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`gcash_reference`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&'),
    `payment_notes` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`payment_notes`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&'),
    `cancellation_reason` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`cancellation_reason`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&')
WHERE `pickup_notes` LIKE '%&%;%' OR `gcash_reference` LIKE '%&%;%' OR `payment_notes` LIKE '%&%;%' OR `cancellation_reason` LIKE '%&%;%';

UPDATE `payment` SET
    `reference_number` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`reference_number`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&'),
    `notes` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`notes`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&')
WHERE `reference_number` LIKE '%&%;%' OR `notes` LIKE '%&%;%';

UPDATE `pos_transaction` SET
    `walkin_customer_name` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`walkin_customer_name`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&'),
    `walkin_contact_number` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`walkin_contact_number`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&'),
    `walkin_address` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`walkin_address`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&'),
    `reference_number` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`reference_number`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&'),
    `void_reason` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`void_reason`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&')
WHERE `walkin_customer_name` LIKE '%&%;%' OR `walkin_contact_number` LIKE '%&%;%' OR `walkin_address` LIKE '%&%;%' OR `reference_number` LIKE '%&%;%' OR `void_reason` LIKE '%&%;%';

UPDATE `service_request` SET
    `concern_description` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`concern_description`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&'),
    `rejection_reason` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`rejection_reason`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&')
WHERE `concern_description` LIKE '%&%;%' OR `rejection_reason` LIKE '%&%;%';

-- Pass 3
UPDATE `user` SET
    `first_name` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`first_name`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&'),
    `middle_name` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`middle_name`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&'),
    `last_name` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`last_name`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&'),
    `username` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`username`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&')
WHERE `first_name` LIKE '%&%;%' OR `middle_name` LIKE '%&%;%' OR `last_name` LIKE '%&%;%' OR `username` LIKE '%&%;%';

UPDATE `customer` SET
    `first_name` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`first_name`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&'),
    `middle_name` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`middle_name`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&'),
    `last_name` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`last_name`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&'),
    `contact_number` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`contact_number`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&'),
    `address` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`address`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&')
WHERE `first_name` LIKE '%&%;%' OR `middle_name` LIKE '%&%;%' OR `last_name` LIKE '%&%;%' OR `contact_number` LIKE '%&%;%' OR `address` LIKE '%&%;%';

UPDATE `vehicle` SET
    `plate_number` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`plate_number`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&'),
    `make` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`make`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&'),
    `model` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`model`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&'),
    `color` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`color`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&'),
    `notes` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`notes`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&')
WHERE `plate_number` LIKE '%&%;%' OR `make` LIKE '%&%;%' OR `model` LIKE '%&%;%' OR `color` LIKE '%&%;%' OR `notes` LIKE '%&%;%';

UPDATE `job_order` SET
    `description` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`description`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&'),
    `cancellation_reason` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`cancellation_reason`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&')
WHERE `description` LIKE '%&%;%' OR `cancellation_reason` LIKE '%&%;%';

UPDATE `job_order_part` SET
    `notes` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`notes`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&')
WHERE `notes` LIKE '%&%;%';

UPDATE `job_order_service` SET
    `notes` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`notes`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&')
WHERE `notes` LIKE '%&%;%';

UPDATE `part_order` SET
    `pickup_notes` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`pickup_notes`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&'),
    `gcash_reference` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`gcash_reference`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&'),
    `payment_notes` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`payment_notes`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&'),
    `cancellation_reason` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`cancellation_reason`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&')
WHERE `pickup_notes` LIKE '%&%;%' OR `gcash_reference` LIKE '%&%;%' OR `payment_notes` LIKE '%&%;%' OR `cancellation_reason` LIKE '%&%;%';

UPDATE `payment` SET
    `reference_number` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`reference_number`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&'),
    `notes` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`notes`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&')
WHERE `reference_number` LIKE '%&%;%' OR `notes` LIKE '%&%;%';

UPDATE `pos_transaction` SET
    `walkin_customer_name` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`walkin_customer_name`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&'),
    `walkin_contact_number` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`walkin_contact_number`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&'),
    `walkin_address` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`walkin_address`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&'),
    `reference_number` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`reference_number`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&'),
    `void_reason` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`void_reason`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&')
WHERE `walkin_customer_name` LIKE '%&%;%' OR `walkin_contact_number` LIKE '%&%;%' OR `walkin_address` LIKE '%&%;%' OR `reference_number` LIKE '%&%;%' OR `void_reason` LIKE '%&%;%';

UPDATE `service_request` SET
    `concern_description` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`concern_description`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&'),
    `rejection_reason` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`rejection_reason`, '&quot;', '"'), '&#039;', CHAR(39)), '&lt;', '<'), '&gt;', '>'), '&amp;', '&')
WHERE `concern_description` LIKE '%&%;%' OR `rejection_reason` LIKE '%&%;%';
