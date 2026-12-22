-- Use an empty database named kape_bela_db. Only the product catalog is included.
SET NAMES utf8mb4;

CREATE TABLE `inventory` (
  `id` int(11) NOT NULL,
  `product_name` varchar(50) DEFAULT NULL,
  `size` varchar(10) DEFAULT NULL,
  `quantity` int(11) DEFAULT NULL,
  `date_received` date DEFAULT NULL,
  `expiration_date` date DEFAULT NULL,
  `inventory_code` varchar(30) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `invoices` (
  `id` int(11) NOT NULL,
  `order_no` varchar(50) NOT NULL,
  `order_date` date NOT NULL,
  `product_name` varchar(100) NOT NULL,
  `size` varchar(20) NOT NULL,
  `quantity` int(11) NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `total_amount` decimal(10,2) NOT NULL,
  `payment_method` varchar(50) NOT NULL,
  `payment_date` date NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `orders` (
  `id` int(11) NOT NULL,
  `order_no` varchar(50) DEFAULT NULL,
  `order_date` date DEFAULT NULL,
  `amount` decimal(10,2) DEFAULT NULL,
  `total_amount` decimal(10,2) DEFAULT NULL,
  `delivery_status` varchar(50) DEFAULT 'Pending',
  `payment_status` varchar(50) DEFAULT 'Unpaid',
  `payment_date` date DEFAULT NULL,
  `payment_method` varchar(100) DEFAULT NULL,
  `customer_name` varchar(100) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `order_items` (
  `id` int(11) NOT NULL,
  `order_no` varchar(50) DEFAULT NULL,
  `product_name` varchar(100) DEFAULT NULL,
  `size` varchar(50) DEFAULT NULL,
  `quantity` int(11) DEFAULT NULL,
  `amount` decimal(10,2) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `prices` (
  `id` int(11) NOT NULL,
  `product_name` varchar(100) DEFAULT NULL,
  `size` varchar(50) DEFAULT NULL,
  `unit_price` decimal(10,2) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `products` (
  `id` int(11) NOT NULL,
  `product_name` varchar(100) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `sales` (
  `id` int(11) NOT NULL,
  `product_name` varchar(100) NOT NULL,
  `size` varchar(20) DEFAULT NULL,
  `quantity_sold` int(11) NOT NULL,
  `date_sold` date NOT NULL,
  `sold_by` varchar(50) NOT NULL,
  `price_per_unit` decimal(10,2) NOT NULL,
  `total_amount` decimal(10,2) NOT NULL,
  `payment_method` varchar(50) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `sizes` (
  `id` int(11) NOT NULL,
  `size_label` varchar(50) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('owner','staff','accountant') NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

ALTER TABLE `inventory`
  ADD PRIMARY KEY (`id`);

ALTER TABLE `invoices`
  ADD PRIMARY KEY (`id`);

ALTER TABLE `orders`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `order_no` (`order_no`);

ALTER TABLE `order_items`
  ADD PRIMARY KEY (`id`),
  ADD KEY `order_no` (`order_no`);

ALTER TABLE `prices`
  ADD PRIMARY KEY (`id`);

ALTER TABLE `products`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `product_name` (`product_name`);

ALTER TABLE `sales`
  ADD PRIMARY KEY (`id`);

ALTER TABLE `sizes`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `size_label` (`size_label`);

ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`);

ALTER TABLE `inventory`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `invoices`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `orders`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `order_items`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `prices`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `products`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `sales`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `sizes`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `order_items`
  ADD CONSTRAINT `order_items_ibfk_1` FOREIGN KEY (`order_no`) REFERENCES `orders` (`order_no`) ON DELETE CASCADE;

INSERT INTO `prices` (`id`, `product_name`, `size`, `unit_price`) VALUES
(1, 'Affogato', '375ml (8c)', 350.00),
(2, 'Biscoff', '375ml (8c)', 350.00),
(3, 'Choco Hazelnut', '375ml (8c)', 325.00),
(4, 'Mocha', '188ml (3c)', 175.00),
(5, 'Affogato', '188ml (3c)', 175.00),
(6, 'Biscoff', '188ml (3c)', 185.00),
(7, 'Choco Hazelnut', '188ml (3c)', 175.00),
(8, 'Spanish Latte', '375ml (8c)', 300.00),
(9, 'Spanish Latte', '188ml (3c)', 165.00),
(10, 'Mocha', '375ml (8c)', 325.00),
(11, 'Affogato', '250ml (5c)', 235.00),
(12, 'Biscoff', '250ml (5c)', 240.00),
(13, 'Choco Hazelnut', '250ml (5c)', 225.00),
(14, 'Mocha', '250ml (5c)', 225.00),
(15, 'Spanish Latte', '250ml (5c)', 210.00),
(16, 'Choco', '188ml (3c)', 165.00),
(17, 'Choco', '250ml (5c)', 200.00),
(18, 'Choco', '375ml (8c)', 300.00),
(19, 'Milk', '375ml (8c)', 330.00),
(20, 'Milk', '250ml (5c)', 185.00);

INSERT INTO `products` (`id`, `product_name`) VALUES
(4, 'Affogato'),
(5, 'Biscoff'),
(6, 'Choco'),
(3, 'Choco Hazelnut'),
(8, 'Milk'),
(2, 'Mocha'),
(1, 'Spanish Latte');

INSERT INTO `sizes` (`id`, `size_label`) VALUES
(2, '188ml (3c)'),
(3, '250ml (5c)'),
(1, '375ml (8c)');
