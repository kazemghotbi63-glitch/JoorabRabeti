CREATE TABLE `delivery_slots` (
  `id` int(10) UNSIGNED NOT NULL,
  `slot_date` date NOT NULL,
  `method` enum('peyk','post','in_person') NOT NULL,
  `slot_label` varchar(40) NOT NULL,
  `slot_start` time NOT NULL,
  `slot_end` time NOT NULL,
  `capacity` int(11) NOT NULL DEFAULT 8,
  `reserved` int(11) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

ALTER TABLE `delivery_slots`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_slot` (`slot_date`,`method`,`slot_label`),
  ADD KEY `idx_slot` (`slot_date`,`method`);

ALTER TABLE `delivery_slots`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;
