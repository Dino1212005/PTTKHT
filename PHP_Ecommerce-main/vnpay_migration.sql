CREATE TABLE IF NOT EXISTS `vnpay_transactions` (
  `vnp_txn_ref` varchar(100) NOT NULL,
  `order_id` int(10) NOT NULL,
  `amount` bigint(20) NOT NULL,
  `payment_status` enum('pending','paid','failed') NOT NULL DEFAULT 'pending',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`vnp_txn_ref`),
  KEY `idx_vnpay_order_id` (`order_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
