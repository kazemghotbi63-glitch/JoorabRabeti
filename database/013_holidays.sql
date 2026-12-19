CREATE TABLE `holidays` (
  `day` date NOT NULL,
  `title` varchar(100) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

ALTER TABLE `holidays`
  ADD PRIMARY KEY (`day`);
