CREATE TABLE `inventory` (
  `product_id` int(10) UNSIGNED NOT NULL,
  `qty_available` int(11) NOT NULL DEFAULT 0,
  `qty_physical` int(11) NOT NULL DEFAULT 0,
  `reserved` int(11) NOT NULL DEFAULT 0,
  `unsellable` int(11) NOT NULL DEFAULT 0,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE `inventory`
  ADD PRIMARY KEY (`product_id`);

ALTER TABLE `inventory`
  ADD CONSTRAINT `inventory_ibfk_1` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`);

DELIMITER $$
CREATE TRIGGER `trg_inventory_sync_avail` BEFORE UPDATE ON `inventory` FOR EACH ROW BEGIN
    SET NEW.`qty_available` = GREATEST(0,
        COALESCE(NEW.`qty_physical`, 0) -
        COALESCE(NEW.`reserved`, 0) -
        COALESCE(NEW.`unsellable`, 0)
    );
END
$$
DELIMITER ;

DELIMITER $$
CREATE TRIGGER `trg_inventory_sync_avail_ins` BEFORE INSERT ON `inventory` FOR EACH ROW BEGIN
    SET NEW.`qty_available` = GREATEST(0,
        COALESCE(NEW.`qty_physical`, 0) -
        COALESCE(NEW.`reserved`, 0) -
        COALESCE(NEW.`unsellable`, 0)
    );
END
$$
DELIMITER ;
