-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: May 08, 2026 at 07:31 AM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `rukma_billing`
--

-- --------------------------------------------------------

--
-- Table structure for table `company_settings`
--

CREATE TABLE `company_settings` (
  `id` int(11) NOT NULL,
  `company_name` varchar(255) NOT NULL,
  `logo_path` varchar(255) DEFAULT NULL,
  `address` text DEFAULT NULL,
  `gstin` varchar(50) DEFAULT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `email` varchar(100) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `company_settings`
--

INSERT INTO `company_settings` (`id`, `company_name`, `logo_path`, `address`, `gstin`, `phone`, `email`, `created_at`, `updated_at`) VALUES
(1, 'rukma groups', 'uploads/logo/1769083750_6972136603ea7.jpeg', 'karaikudi', '33abcde1234f1z5', '9003408669', 'contact@nirubanguna.com', '2026-01-22 12:08:16', '2026-01-23 05:36:03');

-- --------------------------------------------------------

--
-- Table structure for table `customers`
--

CREATE TABLE `customers` (
  `id` int(11) NOT NULL,
  `name` varchar(255) NOT NULL,
  `phone` varchar(20) NOT NULL,
  `email` varchar(100) DEFAULT NULL,
  `address` text DEFAULT NULL,
  `gstin` varchar(50) DEFAULT NULL,
  `status` enum('ACTIVE','INACTIVE') DEFAULT 'ACTIVE',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `driver_salary_payments`
--

CREATE TABLE `driver_salary_payments` (
  `id` int(11) NOT NULL,
  `work_id` int(11) NOT NULL,
  `driver_id` int(11) NOT NULL,
  `salary_id` int(11) NOT NULL,
  `amount_paid` decimal(10,2) NOT NULL,
  `payment_method` varchar(50) DEFAULT 'CASH',
  `payment_date` datetime DEFAULT current_timestamp(),
  `notes` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `driver_work_expenses`
--

CREATE TABLE `driver_work_expenses` (
  `id` int(11) NOT NULL,
  `work_id` int(11) NOT NULL,
  `driver_id` int(11) NOT NULL,
  `expense_type` enum('DIESEL','FOOD','TOLL','OTHER') NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `notes` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `driver_work_salaries`
--

CREATE TABLE `driver_work_salaries` (
  `id` int(11) NOT NULL,
  `work_id` int(11) NOT NULL,
  `driver_id` int(11) NOT NULL,
  `payment_status` enum('PENDING','PAID') DEFAULT 'PENDING',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `base_salary` decimal(10,2) DEFAULT 0.00,
  `total_expenses` decimal(10,2) DEFAULT 0.00,
  `total_salary` decimal(10,2) DEFAULT 0.00,
  `paid_amount` decimal(10,2) DEFAULT 0.00
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `employee_salary_payments`
--

CREATE TABLE `employee_salary_payments` (
  `id` int(11) NOT NULL,
  `work_id` int(11) NOT NULL,
  `employee_id` int(11) NOT NULL,
  `salary_id` int(11) NOT NULL,
  `amount_paid` decimal(10,2) NOT NULL,
  `payment_method` varchar(50) DEFAULT 'CASH',
  `payment_date` datetime DEFAULT current_timestamp(),
  `notes` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `invoices`
--

CREATE TABLE `invoices` (
  `id` int(11) NOT NULL,
  `invoice_no` varchar(50) DEFAULT NULL,
  `quotation_id` int(11) DEFAULT NULL,
  `work_id` int(11) DEFAULT NULL,
  `customer_id` int(11) DEFAULT NULL,
  `invoice_date` date NOT NULL,
  `sub_total` decimal(10,2) NOT NULL,
  `gst_amount` decimal(10,2) NOT NULL,
  `total_amount` decimal(10,2) NOT NULL,
  `paid_amount` decimal(10,2) DEFAULT 0.00,
  `balance_amount` decimal(10,2) NOT NULL,
  `status` enum('OPEN','PARTIAL','PAID','CANCELLED') DEFAULT 'OPEN',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `invoice_items`
--

CREATE TABLE `invoice_items` (
  `id` int(11) NOT NULL,
  `invoice_id` int(11) NOT NULL,
  `product_id` int(11) NOT NULL,
  `price_per_day` decimal(10,2) NOT NULL,
  `gst_percentage` decimal(5,2) NOT NULL DEFAULT 0.00,
  `total_days` int(11) NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `gst_amount` decimal(10,2) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `owner_events`
--

CREATE TABLE `owner_events` (
  `id` int(11) NOT NULL,
  `title` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `event_type` enum('MEETING','FOLLOW_UP','PAYMENT_REMINDER','DELIVERY','MAINTENANCE','PERSONAL','OTHER') NOT NULL DEFAULT 'OTHER',
  `start_datetime` datetime NOT NULL,
  `end_datetime` datetime DEFAULT NULL,
  `all_day` tinyint(1) NOT NULL DEFAULT 0,
  `priority` enum('LOW','MEDIUM','HIGH','URGENT') NOT NULL DEFAULT 'MEDIUM',
  `related_module` enum('NONE','CUSTOMER','INVOICE','WORK','PAYMENT','VEHICLE') NOT NULL DEFAULT 'NONE',
  `related_id` int(11) DEFAULT NULL COMMENT 'Linked record id of module',
  `location` varchar(255) DEFAULT NULL,
  `reminder_enabled` tinyint(1) NOT NULL DEFAULT 1,
  `status` enum('PENDING','COMPLETED','CANCELLED') NOT NULL DEFAULT 'PENDING',
  `completed_at` datetime DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `updated_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `owner_event_reminders`
--

CREATE TABLE `owner_event_reminders` (
  `id` int(11) NOT NULL,
  `event_id` int(11) NOT NULL,
  `remind_before_value` int(11) NOT NULL COMMENT 'e.g. 30',
  `remind_before_unit` enum('MINUTES','HOURS','DAYS') NOT NULL DEFAULT 'MINUTES',
  `reminder_datetime` datetime DEFAULT NULL COMMENT 'Calculated actual reminder time',
  `is_sent` tinyint(1) NOT NULL DEFAULT 0,
  `sent_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `payments`
--

CREATE TABLE `payments` (
  `id` int(11) NOT NULL,
  `invoice_id` int(11) NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `payment_mode` enum('CASH','UPI','BANK') NOT NULL,
  `payment_date` date NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `printer_expenses`
--

CREATE TABLE `printer_expenses` (
  `id` int(11) NOT NULL,
  `expense_no` varchar(50) NOT NULL,
  `printer_id` int(11) DEFAULT NULL COMMENT 'Optional printer/staff linked',
  `expense_name` enum('PAPER','INK','TONER','LAMINATION_SHEET','VINYL','FLEX','FOAM_BOARD','CUTOUT_MATERIAL','BINDING_MATERIAL','PACKING_MATERIAL','MACHINE_SERVICE','MACHINE_PARTS','ELECTRICITY','RENT','TRANSPORT','HELPER_WAGES','DESIGN_CHARGES','OUTSOURCE_PRINTING','MISCELLANEOUS') NOT NULL,
  `description` text DEFAULT NULL,
  `qty` decimal(10,2) NOT NULL DEFAULT 1.00,
  `unit_price` decimal(12,2) NOT NULL,
  `total_amount` decimal(12,2) NOT NULL,
  `expense_date` date NOT NULL,
  `reference_no` varchar(100) DEFAULT NULL,
  `created_by` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `printer_salaries`
--

CREATE TABLE `printer_salaries` (
  `id` int(11) NOT NULL,
  `salary_no` varchar(50) NOT NULL,
  `printer_id` int(11) NOT NULL,
  `salary_amount` decimal(12,2) NOT NULL,
  `bonus_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `deduction_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `final_salary` decimal(12,2) NOT NULL,
  `paid_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `balance_amount` decimal(12,2) NOT NULL,
  `status` enum('UNPAID','PARTIAL','PAID') NOT NULL DEFAULT 'UNPAID',
  `notes` text DEFAULT NULL,
  `created_by` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `printer_salary_payments`
--

CREATE TABLE `printer_salary_payments` (
  `id` int(11) NOT NULL,
  `salary_id` int(11) NOT NULL,
  `payment_date` datetime NOT NULL DEFAULT current_timestamp(),
  `amount` decimal(12,2) NOT NULL,
  `payment_method` enum('CASH','UPI','CARD','BANK_TRANSFER','CHEQUE') NOT NULL DEFAULT 'CASH',
  `reference_no` varchar(100) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `paid_by` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `print_categories`
--

CREATE TABLE `print_categories` (
  `id` int(11) NOT NULL,
  `name` varchar(150) NOT NULL,
  `sort_order` int(11) DEFAULT 0,
  `is_active` tinyint(1) DEFAULT 1,
  `updated_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `print_categories`
--

INSERT INTO `print_categories` (`id`, `name`, `sort_order`, `is_active`, `updated_at`, `created_at`) VALUES
(1, 'Notice', 1, 1, NULL, '2026-04-27 07:00:31'),
(2, 'Colour Notice', 2, 1, NULL, '2026-04-27 07:00:31'),
(3, 'Poster', 3, 1, NULL, '2026-04-27 07:00:31'),
(4, 'Banner', 4, 1, NULL, '2026-04-27 07:00:31'),
(5, 'Offset Printing', 5, 1, '2026-05-02 12:17:08', '2026-04-27 07:00:31'),
(6, 'Cutout', 6, 1, NULL, '2026-04-27 07:00:31'),
(7, 'Sticker', 7, 1, NULL, '2026-04-27 07:00:31'),
(8, 'Visiting Card', 8, 1, NULL, '2026-04-27 07:00:31'),
(9, 'Pamphlet', 9, 1, NULL, '2026-04-27 07:00:31'),
(10, 'Brochure', 10, 1, NULL, '2026-04-27 07:00:31'),
(11, 'Invitation Card', 11, 1, NULL, '2026-04-27 07:00:31'),
(12, 'Bill Book', 12, 1, NULL, '2026-04-27 07:00:31'),
(13, 'Letter Head', 13, 1, NULL, '2026-04-27 07:00:31'),
(14, 'ID Card', 14, 1, NULL, '2026-04-27 07:00:31'),
(15, 'Certificate', 15, 1, NULL, '2026-04-27 07:00:31'),
(16, 'Photo Print', 16, 1, NULL, '2026-04-27 07:00:31'),
(17, 'Vinyl Print', 17, 1, NULL, '2026-04-27 07:00:31'),
(18, 'Sunboard', 18, 1, NULL, '2026-04-27 07:00:31'),
(19, 'Canvas Print', 19, 1, NULL, '2026-04-27 07:00:31'),
(20, 'Custom Printing', 20, 1, NULL, '2026-04-27 07:00:31'),
(21, 'others', 21, 1, NULL, '2026-04-27 07:18:58');

-- --------------------------------------------------------

--
-- Table structure for table `print_invoices`
--

CREATE TABLE `print_invoices` (
  `id` int(11) NOT NULL,
  `invoice_no` varchar(50) NOT NULL,
  `quotation_id` int(11) DEFAULT NULL,
  `customer_id` int(11) NOT NULL,
  `printer_id` int(11) DEFAULT NULL,
  `subtotal` decimal(12,2) DEFAULT 0.00,
  `tax_amount` decimal(12,2) DEFAULT 0.00,
  `discount_amount` decimal(12,2) DEFAULT 0.00,
  `final_total` decimal(12,2) DEFAULT 0.00,
  `paid_amount` decimal(12,2) DEFAULT 0.00,
  `balance_amount` decimal(12,2) DEFAULT 0.00,
  `status` enum('UNPAID','PARTIAL','PAID') DEFAULT 'UNPAID',
  `print_status` enum('PENDING','IN_PROGRESS','PRINTED','DELIVERED') DEFAULT 'PENDING',
  `due_date` date DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `print_invoice_items`
--

CREATE TABLE `print_invoice_items` (
  `id` int(11) NOT NULL,
  `invoice_id` int(11) NOT NULL,
  `product_id` int(11) NOT NULL,
  `variant_id` int(11) DEFAULT NULL,
  `description` varchar(255) DEFAULT NULL,
  `qty` decimal(12,2) NOT NULL,
  `unit_price` decimal(12,2) NOT NULL,
  `width` decimal(10,2) DEFAULT NULL,
  `height` decimal(10,2) DEFAULT NULL,
  `sqft` decimal(10,2) DEFAULT NULL,
  `line_total` decimal(12,2) NOT NULL,
  `custom_specs` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`custom_specs`))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `print_invoice_payments`
--

CREATE TABLE `print_invoice_payments` (
  `id` int(11) NOT NULL,
  `invoice_id` int(11) NOT NULL,
  `payment_date` datetime DEFAULT current_timestamp(),
  `amount` decimal(12,2) NOT NULL,
  `payment_method` enum('CASH','UPI','CARD','BANK_TRANSFER','CHEQUE','OTHER') DEFAULT 'CASH',
  `reference_no` varchar(100) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `received_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `print_products`
--

CREATE TABLE `print_products` (
  `id` int(11) NOT NULL,
  `category_id` int(11) NOT NULL,
  `name` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `pricing_type` enum('PER_UNIT','PER_SQFT','CUSTOM') DEFAULT 'PER_UNIT',
  `base_price` decimal(12,2) NOT NULL,
  `min_qty` int(11) DEFAULT 1,
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `print_product_variants`
--

CREATE TABLE `print_product_variants` (
  `id` int(11) NOT NULL,
  `product_id` int(11) NOT NULL,
  `variant_name` varchar(255) NOT NULL,
  `size_label` varchar(100) DEFAULT NULL,
  `material` varchar(100) DEFAULT NULL,
  `color_type` enum('BLACK_WHITE','COLOR') DEFAULT NULL,
  `extra_price` decimal(12,2) DEFAULT 0.00,
  `is_active` tinyint(1) DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `print_quotations`
--

CREATE TABLE `print_quotations` (
  `id` int(11) NOT NULL,
  `quotation_no` varchar(50) NOT NULL,
  `customer_id` int(11) NOT NULL,
  `printer_id` int(11) DEFAULT NULL COMMENT 'Assigned printer user',
  `subtotal` decimal(12,2) DEFAULT 0.00,
  `tax_amount` decimal(12,2) DEFAULT 0.00,
  `discount_amount` decimal(12,2) DEFAULT 0.00,
  `final_total` decimal(12,2) DEFAULT 0.00,
  `valid_until` date DEFAULT NULL,
  `status` enum('DRAFT','SENT','APPROVED','REJECTED','CONVERTED','CANCELLED') DEFAULT 'DRAFT',
  `notes` text DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `print_quotation_items`
--

CREATE TABLE `print_quotation_items` (
  `id` int(11) NOT NULL,
  `quotation_id` int(11) NOT NULL,
  `product_id` int(11) NOT NULL,
  `variant_id` int(11) DEFAULT NULL,
  `description` varchar(255) DEFAULT NULL,
  `qty` decimal(12,2) NOT NULL,
  `unit_price` decimal(12,2) NOT NULL,
  `width` decimal(10,2) DEFAULT NULL,
  `height` decimal(10,2) DEFAULT NULL,
  `sqft` decimal(10,2) DEFAULT NULL,
  `line_total` decimal(12,2) NOT NULL,
  `custom_specs` longtext DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `products`
--

CREATE TABLE `products` (
  `id` int(11) NOT NULL,
  `product_name` varchar(255) NOT NULL,
  `product_type` enum('LED','PLACE_RENT') NOT NULL,
  `location` varchar(255) DEFAULT NULL,
  `size` varchar(100) DEFAULT NULL,
  `status` enum('ACTIVE','INACTIVE') DEFAULT 'ACTIVE',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `product_bookings`
--

CREATE TABLE `product_bookings` (
  `id` int(11) NOT NULL,
  `product_id` int(11) NOT NULL,
  `invoice_id` int(11) DEFAULT NULL,
  `from_date` date NOT NULL,
  `to_date` date NOT NULL,
  `status` enum('BOOKED','CANCELLED') DEFAULT 'BOOKED',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `quotations`
--

CREATE TABLE `quotations` (
  `id` int(11) NOT NULL,
  `quotation_no` varchar(50) DEFAULT NULL,
  `customer_id` int(11) NOT NULL,
  `from_date` date NOT NULL,
  `to_date` date NOT NULL,
  `total_days` int(11) NOT NULL,
  `sub_total` decimal(10,2) NOT NULL,
  `gst_amount` decimal(10,2) NOT NULL,
  `grand_total` decimal(10,2) NOT NULL,
  `status` enum('DRAFT','SENT','APPROVED','REJECTED','CANCELLED') DEFAULT 'DRAFT',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `sent_at` datetime DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `quotation_items`
--

CREATE TABLE `quotation_items` (
  `id` int(11) NOT NULL,
  `quotation_id` int(11) NOT NULL,
  `product_id` int(11) NOT NULL,
  `price_per_day` decimal(10,2) NOT NULL,
  `gst_percentage` decimal(5,2) NOT NULL DEFAULT 0.00,
  `total_days` int(11) NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `gst_amount` decimal(10,2) NOT NULL DEFAULT 0.00
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `units`
--

CREATE TABLE `units` (
  `id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `status` enum('ACTIVE','INACTIVE') DEFAULT 'ACTIVE',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `units`
--

INSERT INTO `units` (`id`, `name`, `description`, `status`, `created_at`, `updated_at`) VALUES
(1, 'Box', 'Box', 'ACTIVE', '2026-04-08 08:41:16', '2026-04-08 08:49:44'),
(2, 'Laptop', 'Laptop', 'ACTIVE', '2026-04-08 08:41:16', '2026-04-08 08:41:16'),
(3, 'Wire', 'Wire', 'ACTIVE', '2026-04-08 08:41:16', '2026-04-08 08:41:16'),
(4, 'Transmitter', 'Transmitter', 'ACTIVE', '2026-04-08 08:41:16', '2026-04-08 08:41:16'),
(5, 'Adaptor', 'Adaptor', 'ACTIVE', '2026-04-08 08:41:16', '2026-04-08 08:41:16'),
(6, 'HDMI Cable', 'HDMI Cable', 'ACTIVE', '2026-04-08 08:41:16', '2026-04-08 08:41:16'),
(7, 'LAN Cable', 'LAN Cable', 'ACTIVE', '2026-04-08 08:41:16', '2026-04-08 08:41:16'),
(8, 'Additional Units', 'Additional Units', 'ACTIVE', '2026-04-08 08:41:16', '2026-04-08 08:41:16');

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `name` varchar(150) NOT NULL,
  `username` varchar(100) NOT NULL,
  `email` varchar(150) NOT NULL,
  `mobile` varchar(15) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('OWNER','STAFF','EMPLOYEE','DRIVER','PRINTER') DEFAULT 'STAFF',
  `status` enum('ACTIVE','INACTIVE') DEFAULT 'ACTIVE',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `name`, `username`, `email`, `mobile`, `password`, `role`, `status`, `created_at`) VALUES
(1, 'sriram', 'dheeran_sriram', 'sriram@gmail.com', '', '$2y$10$MIsvN8Zojn6ZKaVvQvQzZuzxBOprhzAOJ9g6sZ57vejteVoW05/fa', 'OWNER', 'ACTIVE', '2026-01-20 06:38:59'),
(2, 'John', 'john123', 'john@gmail.com', '9870043210', '$2y$10$hDc5hrwF83IdWtCSiW2mc.5xKaWxsF9qjdas6kB06Y2pZ8Rp1HcbS', 'STAFF', 'ACTIVE', '2026-04-08 05:42:20'),
(9, 'Ravi Kumar', 'ravi_kumar', 'ravi@gmail.com', '9872223210', '$2y$10$15RPgVg1BBaUQ989N0keje8fcEURIcsC/aK/vHBXRKR/Pnw7Rf62q', 'DRIVER', 'ACTIVE', '2026-04-13 07:15:46'),
(10, 'sunil Kumar', 'sunil_kumar', 'sunil@gmail.com', '9072223210', '$2y$10$oOFRtyX0H3CQ7kyk8z8B8uljK1xNmKnSB0Fh5BMjUNRKzZQF4qX66', 'EMPLOYEE', 'ACTIVE', '2026-04-13 07:25:06'),
(11, 'printer1', 'printer1', 'printer1@gmail.com', '9062223210', '$2y$10$42qE5BFXRUHdASW/ePAxcOS.AG4NyAnfYZJXHbPwXY/LgNEwt4L8e', 'PRINTER', 'ACTIVE', '2026-04-27 06:14:48');

-- --------------------------------------------------------

--
-- Table structure for table `vehicles`
--

CREATE TABLE `vehicles` (
  `id` int(11) NOT NULL,
  `vehicle_number` varchar(50) NOT NULL,
  `vehicle_name` varchar(100) DEFAULT NULL,
  `status` enum('ACTIVE','INACTIVE') DEFAULT 'ACTIVE',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `vehicle_invoices`
--

CREATE TABLE `vehicle_invoices` (
  `id` int(11) NOT NULL,
  `work_id` int(11) NOT NULL,
  `customer_id` int(11) NOT NULL,
  `from_date` date NOT NULL,
  `to_date` date NOT NULL,
  `total_days` int(11) NOT NULL DEFAULT 1,
  `subtotal` decimal(12,2) NOT NULL DEFAULT 0.00,
  `fabrication_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `discount_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `tax_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `final_total` decimal(12,2) NOT NULL DEFAULT 0.00,
  `paid_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `balance_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `status` enum('UNPAID','PARTIAL','PAID') NOT NULL DEFAULT 'UNPAID',
  `notes` text DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `updated_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `vehicle_invoice_items`
--

CREATE TABLE `vehicle_invoice_items` (
  `id` int(11) NOT NULL,
  `invoice_id` int(11) NOT NULL,
  `item_type` enum('VEHICLE','PRODUCT','MANUAL') NOT NULL DEFAULT 'MANUAL',
  `vehicle_id` int(11) DEFAULT NULL,
  `product_id` int(11) DEFAULT NULL,
  `description` varchar(255) DEFAULT NULL,
  `rent_per_day` decimal(12,2) NOT NULL DEFAULT 0.00,
  `qty` int(11) NOT NULL DEFAULT 1,
  `km_limit` int(11) NOT NULL DEFAULT 0,
  `actual_km` int(11) NOT NULL DEFAULT 0,
  `extra_km` int(11) NOT NULL DEFAULT 0,
  `extra_km_rate` decimal(12,2) NOT NULL DEFAULT 0.00,
  `extra_km_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `line_subtotal` decimal(12,2) NOT NULL DEFAULT 0.00,
  `total` decimal(12,2) NOT NULL DEFAULT 0.00,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `vehicle_invoice_payments`
--

CREATE TABLE `vehicle_invoice_payments` (
  `id` int(11) NOT NULL,
  `invoice_id` int(11) NOT NULL,
  `payment_date` datetime NOT NULL DEFAULT current_timestamp(),
  `amount` decimal(12,2) NOT NULL,
  `payment_method` enum('CASH','BANK_TRANSFER','UPI','CARD','CHEQUE','OTHER') NOT NULL DEFAULT 'CASH',
  `reference_no` varchar(100) DEFAULT NULL COMMENT 'Txn ID / Cheque No / UTR / Ref',
  `notes` text DEFAULT NULL,
  `received_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `vehicle_products`
--

CREATE TABLE `vehicle_products` (
  `id` int(11) NOT NULL,
  `name` varchar(150) NOT NULL,
  `category` enum('LED','MIC','FLEX','BRANDING','OTHER') DEFAULT 'OTHER',
  `description` text DEFAULT NULL,
  `status` enum('ACTIVE','INACTIVE') DEFAULT 'ACTIVE',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `vehicle_quotations`
--

CREATE TABLE `vehicle_quotations` (
  `id` int(11) NOT NULL,
  `customer_id` int(11) NOT NULL,
  `from_date` date DEFAULT NULL,
  `to_date` date DEFAULT NULL,
  `total_days` int(11) DEFAULT 0,
  `total_amount` decimal(10,2) DEFAULT 0.00,
  `status` enum('DRAFT','APPROVED','REJECTED') DEFAULT 'DRAFT',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `vehicle_quotation_items`
--

CREATE TABLE `vehicle_quotation_items` (
  `id` int(11) NOT NULL,
  `quotation_id` int(11) NOT NULL,
  `type` enum('VEHICLE','PRODUCT') NOT NULL,
  `product_id` int(11) DEFAULT NULL,
  `vehicle_id` int(11) DEFAULT NULL,
  `description` varchar(255) DEFAULT NULL,
  `price_per_day` decimal(10,2) NOT NULL,
  `no_of_days` int(11) NOT NULL,
  `km_limit` int(11) DEFAULT 50,
  `extra_km` int(11) DEFAULT 0,
  `extra_km_charge` decimal(10,2) DEFAULT 0.00,
  `total` decimal(10,2) DEFAULT 0.00
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `vehicle_works`
--

CREATE TABLE `vehicle_works` (
  `id` int(11) NOT NULL,
  `quotation_id` int(11) NOT NULL,
  `driver_id` int(11) NOT NULL,
  `start_date` date DEFAULT NULL,
  `end_date` date DEFAULT NULL,
  `actual_km` int(11) DEFAULT 0,
  `status` enum('ASSIGNED','IN_PROGRESS','COMPLETED') DEFAULT 'ASSIGNED',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `start_km` int(11) DEFAULT 0,
  `end_km` int(11) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `works`
--

CREATE TABLE `works` (
  `id` int(11) NOT NULL,
  `quotation_id` int(11) NOT NULL,
  `work_name` varchar(150) NOT NULL,
  `description` text DEFAULT NULL,
  `assigned_staff_id` int(11) DEFAULT NULL,
  `work_location` varchar(255) DEFAULT NULL,
  `status` enum('PENDING','ASSIGNED','IN_PROGRESS','ON_HOLD','COMPLETED','CANCELLED') DEFAULT 'PENDING',
  `notes` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `work_employee_assignments`
--

CREATE TABLE `work_employee_assignments` (
  `id` int(11) NOT NULL,
  `work_id` int(11) NOT NULL,
  `employee_id` int(11) NOT NULL,
  `role` enum('FABRICATION','INSTALLATION','HELPER') DEFAULT 'FABRICATION',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `work_employee_assignments`
--

INSERT INTO `work_employee_assignments` (`id`, `work_id`, `employee_id`, `role`, `created_at`) VALUES
(1, 1, 10, 'FABRICATION', '2026-04-16 07:23:22');

-- --------------------------------------------------------

--
-- Table structure for table `work_employee_salaries`
--

CREATE TABLE `work_employee_salaries` (
  `id` int(11) NOT NULL,
  `work_id` int(11) NOT NULL,
  `employee_id` int(11) NOT NULL,
  `salary_amount` decimal(10,2) NOT NULL,
  `payment_status` enum('PENDING','PAID') DEFAULT 'PENDING',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `paid_amount` decimal(10,2) DEFAULT 0.00
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `work_employee_salaries`
--

INSERT INTO `work_employee_salaries` (`id`, `work_id`, `employee_id`, `salary_amount`, `payment_status`, `created_at`, `paid_amount`) VALUES
(1, 1, 10, 1200.00, 'PAID', '2026-04-16 07:23:22', 1200.00);

-- --------------------------------------------------------

--
-- Table structure for table `work_expenses`
--

CREATE TABLE `work_expenses` (
  `id` int(11) NOT NULL,
  `work_id` int(11) NOT NULL,
  `staff_id` int(11) NOT NULL,
  `salary_amount` decimal(10,2) DEFAULT 0.00,
  `extra_expense` decimal(10,2) DEFAULT 0.00,
  `total_expense` decimal(10,2) GENERATED ALWAYS AS (`salary_amount` + `extra_expense`) STORED,
  `paid_amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `balance_amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `payment_status` enum('UNPAID','PARTIAL','PAID') NOT NULL DEFAULT 'UNPAID',
  `extra_expense_description` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `work_expense_items`
--

CREATE TABLE `work_expense_items` (
  `id` int(11) NOT NULL,
  `work_id` int(11) NOT NULL,
  `created_by` int(11) DEFAULT NULL,
  `expense_type` enum('SALARY','PETROL','TEA','FOOD','OTHER') NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `work_expense_items`
--

INSERT INTO `work_expense_items` (`id`, `work_id`, `created_by`, `expense_type`, `amount`, `description`, `created_at`) VALUES
(3, 2, 8, 'PETROL', 150.00, 'Petrol', '2026-04-30 06:08:52'),
(4, 2, 8, 'TEA', 100.00, 'Updated tea expense', '2026-04-30 06:08:52');

-- --------------------------------------------------------

--
-- Table structure for table `work_expense_payments`
--

CREATE TABLE `work_expense_payments` (
  `id` int(11) NOT NULL,
  `work_expense_id` int(11) NOT NULL,
  `work_id` int(11) NOT NULL,
  `staff_id` int(11) NOT NULL,
  `amount_paid` decimal(10,2) NOT NULL,
  `payment_method` enum('CASH','UPI','BANK_TRANSFER','CARD','CHEQUE','OTHER') NOT NULL DEFAULT 'CASH',
  `reference_no` varchar(100) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `payment_date` datetime NOT NULL DEFAULT current_timestamp(),
  `received_by` int(11) DEFAULT NULL COMMENT 'Owner/User who recorded payment',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `work_fabrication_charges`
--

CREATE TABLE `work_fabrication_charges` (
  `id` int(11) NOT NULL,
  `work_id` int(11) NOT NULL,
  `type` enum('FLEX','FABRICATION','INSTALLATION') NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `amount` decimal(10,2) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `work_fabrication_charges`
--

INSERT INTO `work_fabrication_charges` (`id`, `work_id`, `type`, `description`, `amount`, `created_at`) VALUES
(1, 1, 'FABRICATION', 'Updated Door Frame Welding', 3200.00, '2026-04-25 10:36:20');

-- --------------------------------------------------------

--
-- Table structure for table `work_material_items`
--

CREATE TABLE `work_material_items` (
  `id` int(11) NOT NULL,
  `work_id` int(11) NOT NULL,
  `unit_id` int(11) NOT NULL,
  `movement_type` enum('ISSUED','RETURNED') NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `work_material_items`
--

INSERT INTO `work_material_items` (`id`, `work_id`, `unit_id`, `movement_type`, `created_at`) VALUES
(1, 2, 3, 'RETURNED', '2026-04-08 11:12:01');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `company_settings`
--
ALTER TABLE `company_settings`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `customers`
--
ALTER TABLE `customers`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `driver_salary_payments`
--
ALTER TABLE `driver_salary_payments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `work_id` (`work_id`),
  ADD KEY `driver_id` (`driver_id`),
  ADD KEY `salary_id` (`salary_id`);

--
-- Indexes for table `driver_work_expenses`
--
ALTER TABLE `driver_work_expenses`
  ADD PRIMARY KEY (`id`),
  ADD KEY `work_id` (`work_id`),
  ADD KEY `driver_id` (`driver_id`);

--
-- Indexes for table `driver_work_salaries`
--
ALTER TABLE `driver_work_salaries`
  ADD PRIMARY KEY (`id`),
  ADD KEY `work_id` (`work_id`),
  ADD KEY `driver_id` (`driver_id`);

--
-- Indexes for table `employee_salary_payments`
--
ALTER TABLE `employee_salary_payments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `work_id` (`work_id`),
  ADD KEY `employee_id` (`employee_id`),
  ADD KEY `salary_id` (`salary_id`);

--
-- Indexes for table `invoices`
--
ALTER TABLE `invoices`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `invoice_no` (`invoice_no`),
  ADD KEY `quotation_id` (`quotation_id`);

--
-- Indexes for table `invoice_items`
--
ALTER TABLE `invoice_items`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_inv_items_invoice_2026` (`invoice_id`),
  ADD KEY `fk_inv_items_product_2026` (`product_id`);

--
-- Indexes for table `owner_events`
--
ALTER TABLE `owner_events`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_owner_events_start` (`start_datetime`),
  ADD KEY `idx_owner_events_status` (`status`),
  ADD KEY `idx_owner_events_type` (`event_type`);

--
-- Indexes for table `owner_event_reminders`
--
ALTER TABLE `owner_event_reminders`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_event_reminders_datetime` (`reminder_datetime`),
  ADD KEY `idx_event_reminders_sent` (`is_sent`),
  ADD KEY `fk_event_reminders_event` (`event_id`);

--
-- Indexes for table `payments`
--
ALTER TABLE `payments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `invoice_id` (`invoice_id`);

--
-- Indexes for table `printer_expenses`
--
ALTER TABLE `printer_expenses`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `expense_no` (`expense_no`),
  ADD KEY `fk_printer_exp_printer` (`printer_id`),
  ADD KEY `fk_printer_exp_created_by` (`created_by`);

--
-- Indexes for table `printer_salaries`
--
ALTER TABLE `printer_salaries`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `salary_no` (`salary_no`),
  ADD KEY `fk_printer_salary_printer` (`printer_id`),
  ADD KEY `fk_printer_salary_created_by` (`created_by`);

--
-- Indexes for table `printer_salary_payments`
--
ALTER TABLE `printer_salary_payments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_salary_payment_salary` (`salary_id`),
  ADD KEY `fk_salary_payment_paidby` (`paid_by`);

--
-- Indexes for table `print_categories`
--
ALTER TABLE `print_categories`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `print_invoices`
--
ALTER TABLE `print_invoices`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `invoice_no` (`invoice_no`),
  ADD KEY `quotation_id` (`quotation_id`),
  ADD KEY `customer_id` (`customer_id`),
  ADD KEY `printer_id` (`printer_id`);

--
-- Indexes for table `print_invoice_items`
--
ALTER TABLE `print_invoice_items`
  ADD PRIMARY KEY (`id`),
  ADD KEY `invoice_id` (`invoice_id`),
  ADD KEY `product_id` (`product_id`),
  ADD KEY `variant_id` (`variant_id`);

--
-- Indexes for table `print_invoice_payments`
--
ALTER TABLE `print_invoice_payments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `invoice_id` (`invoice_id`),
  ADD KEY `received_by` (`received_by`);

--
-- Indexes for table `print_products`
--
ALTER TABLE `print_products`
  ADD PRIMARY KEY (`id`),
  ADD KEY `category_id` (`category_id`);

--
-- Indexes for table `print_product_variants`
--
ALTER TABLE `print_product_variants`
  ADD PRIMARY KEY (`id`),
  ADD KEY `product_id` (`product_id`);

--
-- Indexes for table `print_quotations`
--
ALTER TABLE `print_quotations`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `quotation_no` (`quotation_no`),
  ADD KEY `customer_id` (`customer_id`),
  ADD KEY `printer_id` (`printer_id`);

--
-- Indexes for table `print_quotation_items`
--
ALTER TABLE `print_quotation_items`
  ADD PRIMARY KEY (`id`),
  ADD KEY `quotation_id` (`quotation_id`),
  ADD KEY `product_id` (`product_id`),
  ADD KEY `variant_id` (`variant_id`);

--
-- Indexes for table `products`
--
ALTER TABLE `products`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `product_bookings`
--
ALTER TABLE `product_bookings`
  ADD PRIMARY KEY (`id`),
  ADD KEY `product_id` (`product_id`),
  ADD KEY `invoice_id` (`invoice_id`);

--
-- Indexes for table `quotations`
--
ALTER TABLE `quotations`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `quotation_no` (`quotation_no`),
  ADD KEY `customer_id` (`customer_id`);

--
-- Indexes for table `quotation_items`
--
ALTER TABLE `quotation_items`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_quote_block` (`quotation_id`,`product_id`),
  ADD KEY `quotation_id` (`quotation_id`),
  ADD KEY `product_id` (`product_id`);

--
-- Indexes for table `units`
--
ALTER TABLE `units`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `name` (`name`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`),
  ADD UNIQUE KEY `username_2` (`username`),
  ADD UNIQUE KEY `email` (`email`),
  ADD UNIQUE KEY `mobile` (`mobile`);

--
-- Indexes for table `vehicles`
--
ALTER TABLE `vehicles`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `vehicle_number` (`vehicle_number`);

--
-- Indexes for table `vehicle_invoices`
--
ALTER TABLE `vehicle_invoices`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_vehicle_invoice_work` (`work_id`),
  ADD KEY `idx_vehicle_invoice_customer` (`customer_id`);

--
-- Indexes for table `vehicle_invoice_items`
--
ALTER TABLE `vehicle_invoice_items`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_invoice_items_invoice` (`invoice_id`);

--
-- Indexes for table `vehicle_invoice_payments`
--
ALTER TABLE `vehicle_invoice_payments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_vehicle_invoice_payment_invoice` (`invoice_id`),
  ADD KEY `idx_vehicle_invoice_payment_date` (`payment_date`);

--
-- Indexes for table `vehicle_products`
--
ALTER TABLE `vehicle_products`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `vehicle_quotations`
--
ALTER TABLE `vehicle_quotations`
  ADD PRIMARY KEY (`id`),
  ADD KEY `customer_id` (`customer_id`);

--
-- Indexes for table `vehicle_quotation_items`
--
ALTER TABLE `vehicle_quotation_items`
  ADD PRIMARY KEY (`id`),
  ADD KEY `quotation_id` (`quotation_id`),
  ADD KEY `product_id` (`product_id`),
  ADD KEY `fk_vehicle_q_items_vehicle` (`vehicle_id`);

--
-- Indexes for table `vehicle_works`
--
ALTER TABLE `vehicle_works`
  ADD PRIMARY KEY (`id`),
  ADD KEY `quotation_id` (`quotation_id`),
  ADD KEY `driver_id` (`driver_id`);

--
-- Indexes for table `works`
--
ALTER TABLE `works`
  ADD PRIMARY KEY (`id`),
  ADD KEY `quotation_id` (`quotation_id`),
  ADD KEY `assigned_staff_id` (`assigned_staff_id`);

--
-- Indexes for table `work_employee_assignments`
--
ALTER TABLE `work_employee_assignments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `work_id` (`work_id`),
  ADD KEY `employee_id` (`employee_id`);

--
-- Indexes for table `work_employee_salaries`
--
ALTER TABLE `work_employee_salaries`
  ADD PRIMARY KEY (`id`),
  ADD KEY `work_id` (`work_id`),
  ADD KEY `employee_id` (`employee_id`);

--
-- Indexes for table `work_expenses`
--
ALTER TABLE `work_expenses`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `work_id` (`work_id`),
  ADD KEY `staff_id` (`staff_id`);

--
-- Indexes for table `work_expense_items`
--
ALTER TABLE `work_expense_items`
  ADD PRIMARY KEY (`id`),
  ADD KEY `work_id` (`work_id`);

--
-- Indexes for table `work_expense_payments`
--
ALTER TABLE `work_expense_payments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_work_expense_payment_expense` (`work_expense_id`),
  ADD KEY `fk_work_expense_payment_work` (`work_id`),
  ADD KEY `fk_work_expense_payment_staff` (`staff_id`),
  ADD KEY `fk_work_expense_payment_received_by` (`received_by`);

--
-- Indexes for table `work_fabrication_charges`
--
ALTER TABLE `work_fabrication_charges`
  ADD PRIMARY KEY (`id`),
  ADD KEY `work_id` (`work_id`);

--
-- Indexes for table `work_material_items`
--
ALTER TABLE `work_material_items`
  ADD PRIMARY KEY (`id`),
  ADD KEY `work_id` (`work_id`),
  ADD KEY `unit_id` (`unit_id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `company_settings`
--
ALTER TABLE `company_settings`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `customers`
--
ALTER TABLE `customers`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `driver_salary_payments`
--
ALTER TABLE `driver_salary_payments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `driver_work_expenses`
--
ALTER TABLE `driver_work_expenses`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `driver_work_salaries`
--
ALTER TABLE `driver_work_salaries`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `employee_salary_payments`
--
ALTER TABLE `employee_salary_payments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `invoices`
--
ALTER TABLE `invoices`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `invoice_items`
--
ALTER TABLE `invoice_items`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `owner_events`
--
ALTER TABLE `owner_events`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `owner_event_reminders`
--
ALTER TABLE `owner_event_reminders`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `payments`
--
ALTER TABLE `payments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `printer_expenses`
--
ALTER TABLE `printer_expenses`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `printer_salaries`
--
ALTER TABLE `printer_salaries`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `printer_salary_payments`
--
ALTER TABLE `printer_salary_payments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `print_categories`
--
ALTER TABLE `print_categories`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=22;

--
-- AUTO_INCREMENT for table `print_invoices`
--
ALTER TABLE `print_invoices`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `print_invoice_items`
--
ALTER TABLE `print_invoice_items`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `print_invoice_payments`
--
ALTER TABLE `print_invoice_payments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `print_products`
--
ALTER TABLE `print_products`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `print_product_variants`
--
ALTER TABLE `print_product_variants`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `print_quotations`
--
ALTER TABLE `print_quotations`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `print_quotation_items`
--
ALTER TABLE `print_quotation_items`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `products`
--
ALTER TABLE `products`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `product_bookings`
--
ALTER TABLE `product_bookings`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `quotations`
--
ALTER TABLE `quotations`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `quotation_items`
--
ALTER TABLE `quotation_items`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `units`
--
ALTER TABLE `units`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=12;

--
-- AUTO_INCREMENT for table `vehicles`
--
ALTER TABLE `vehicles`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `vehicle_invoices`
--
ALTER TABLE `vehicle_invoices`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `vehicle_invoice_items`
--
ALTER TABLE `vehicle_invoice_items`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `vehicle_invoice_payments`
--
ALTER TABLE `vehicle_invoice_payments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `vehicle_products`
--
ALTER TABLE `vehicle_products`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `vehicle_quotations`
--
ALTER TABLE `vehicle_quotations`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `vehicle_quotation_items`
--
ALTER TABLE `vehicle_quotation_items`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `vehicle_works`
--
ALTER TABLE `vehicle_works`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `works`
--
ALTER TABLE `works`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `work_employee_assignments`
--
ALTER TABLE `work_employee_assignments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `work_employee_salaries`
--
ALTER TABLE `work_employee_salaries`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `work_expenses`
--
ALTER TABLE `work_expenses`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `work_expense_items`
--
ALTER TABLE `work_expense_items`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `work_expense_payments`
--
ALTER TABLE `work_expense_payments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `work_fabrication_charges`
--
ALTER TABLE `work_fabrication_charges`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `work_material_items`
--
ALTER TABLE `work_material_items`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `driver_work_expenses`
--
ALTER TABLE `driver_work_expenses`
  ADD CONSTRAINT `driver_work_expenses_ibfk_1` FOREIGN KEY (`work_id`) REFERENCES `vehicle_works` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `driver_work_expenses_ibfk_2` FOREIGN KEY (`driver_id`) REFERENCES `users` (`id`);

--
-- Constraints for table `driver_work_salaries`
--
ALTER TABLE `driver_work_salaries`
  ADD CONSTRAINT `driver_work_salaries_ibfk_1` FOREIGN KEY (`work_id`) REFERENCES `vehicle_works` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `driver_work_salaries_ibfk_2` FOREIGN KEY (`driver_id`) REFERENCES `users` (`id`);

--
-- Constraints for table `invoices`
--
ALTER TABLE `invoices`
  ADD CONSTRAINT `invoices_ibfk_1` FOREIGN KEY (`quotation_id`) REFERENCES `quotations` (`id`);

--
-- Constraints for table `invoice_items`
--
ALTER TABLE `invoice_items`
  ADD CONSTRAINT `fk_inv_items_invoice_2026` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_inv_items_product_2026` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`);

--
-- Constraints for table `owner_event_reminders`
--
ALTER TABLE `owner_event_reminders`
  ADD CONSTRAINT `fk_event_reminders_event` FOREIGN KEY (`event_id`) REFERENCES `owner_events` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `payments`
--
ALTER TABLE `payments`
  ADD CONSTRAINT `payments_ibfk_1` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`);

--
-- Constraints for table `printer_expenses`
--
ALTER TABLE `printer_expenses`
  ADD CONSTRAINT `fk_printer_exp_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`),
  ADD CONSTRAINT `fk_printer_exp_printer` FOREIGN KEY (`printer_id`) REFERENCES `users` (`id`);

--
-- Constraints for table `printer_salaries`
--
ALTER TABLE `printer_salaries`
  ADD CONSTRAINT `fk_printer_salary_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`),
  ADD CONSTRAINT `fk_printer_salary_printer` FOREIGN KEY (`printer_id`) REFERENCES `users` (`id`);

--
-- Constraints for table `printer_salary_payments`
--
ALTER TABLE `printer_salary_payments`
  ADD CONSTRAINT `fk_salary_payment_paidby` FOREIGN KEY (`paid_by`) REFERENCES `users` (`id`),
  ADD CONSTRAINT `fk_salary_payment_salary` FOREIGN KEY (`salary_id`) REFERENCES `printer_salaries` (`id`);

--
-- Constraints for table `print_invoices`
--
ALTER TABLE `print_invoices`
  ADD CONSTRAINT `print_invoices_ibfk_1` FOREIGN KEY (`quotation_id`) REFERENCES `print_quotations` (`id`),
  ADD CONSTRAINT `print_invoices_ibfk_2` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`),
  ADD CONSTRAINT `print_invoices_ibfk_3` FOREIGN KEY (`printer_id`) REFERENCES `users` (`id`);

--
-- Constraints for table `print_invoice_items`
--
ALTER TABLE `print_invoice_items`
  ADD CONSTRAINT `print_invoice_items_ibfk_1` FOREIGN KEY (`invoice_id`) REFERENCES `print_invoices` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `print_invoice_items_ibfk_2` FOREIGN KEY (`product_id`) REFERENCES `print_products` (`id`),
  ADD CONSTRAINT `print_invoice_items_ibfk_3` FOREIGN KEY (`variant_id`) REFERENCES `print_product_variants` (`id`);

--
-- Constraints for table `print_invoice_payments`
--
ALTER TABLE `print_invoice_payments`
  ADD CONSTRAINT `print_invoice_payments_ibfk_1` FOREIGN KEY (`invoice_id`) REFERENCES `print_invoices` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `print_invoice_payments_ibfk_2` FOREIGN KEY (`received_by`) REFERENCES `users` (`id`);

--
-- Constraints for table `print_products`
--
ALTER TABLE `print_products`
  ADD CONSTRAINT `print_products_ibfk_1` FOREIGN KEY (`category_id`) REFERENCES `print_categories` (`id`);

--
-- Constraints for table `print_product_variants`
--
ALTER TABLE `print_product_variants`
  ADD CONSTRAINT `print_product_variants_ibfk_1` FOREIGN KEY (`product_id`) REFERENCES `print_products` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `print_quotations`
--
ALTER TABLE `print_quotations`
  ADD CONSTRAINT `print_quotations_ibfk_1` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`),
  ADD CONSTRAINT `print_quotations_ibfk_2` FOREIGN KEY (`printer_id`) REFERENCES `users` (`id`);

--
-- Constraints for table `print_quotation_items`
--
ALTER TABLE `print_quotation_items`
  ADD CONSTRAINT `print_quotation_items_ibfk_1` FOREIGN KEY (`quotation_id`) REFERENCES `print_quotations` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `print_quotation_items_ibfk_2` FOREIGN KEY (`product_id`) REFERENCES `print_products` (`id`),
  ADD CONSTRAINT `print_quotation_items_ibfk_3` FOREIGN KEY (`variant_id`) REFERENCES `print_product_variants` (`id`);

--
-- Constraints for table `product_bookings`
--
ALTER TABLE `product_bookings`
  ADD CONSTRAINT `product_bookings_ibfk_1` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`),
  ADD CONSTRAINT `product_bookings_ibfk_2` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`);

--
-- Constraints for table `quotations`
--
ALTER TABLE `quotations`
  ADD CONSTRAINT `quotations_ibfk_1` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`);

--
-- Constraints for table `quotation_items`
--
ALTER TABLE `quotation_items`
  ADD CONSTRAINT `quotation_items_ibfk_1` FOREIGN KEY (`quotation_id`) REFERENCES `quotations` (`id`),
  ADD CONSTRAINT `quotation_items_ibfk_2` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`);

--
-- Constraints for table `vehicle_invoices`
--
ALTER TABLE `vehicle_invoices`
  ADD CONSTRAINT `fk_vehicle_invoice_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_vehicle_invoice_work` FOREIGN KEY (`work_id`) REFERENCES `vehicle_works` (`id`) ON UPDATE CASCADE;

--
-- Constraints for table `vehicle_invoice_items`
--
ALTER TABLE `vehicle_invoice_items`
  ADD CONSTRAINT `fk_invoice_items_invoice` FOREIGN KEY (`invoice_id`) REFERENCES `vehicle_invoices` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `vehicle_invoice_payments`
--
ALTER TABLE `vehicle_invoice_payments`
  ADD CONSTRAINT `fk_vehicle_invoice_payment_invoice` FOREIGN KEY (`invoice_id`) REFERENCES `vehicle_invoices` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `vehicle_quotations`
--
ALTER TABLE `vehicle_quotations`
  ADD CONSTRAINT `vehicle_quotations_ibfk_1` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`);

--
-- Constraints for table `vehicle_quotation_items`
--
ALTER TABLE `vehicle_quotation_items`
  ADD CONSTRAINT `fk_vehicle_q_items_vehicle` FOREIGN KEY (`vehicle_id`) REFERENCES `vehicles` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `vehicle_quotation_items_ibfk_1` FOREIGN KEY (`quotation_id`) REFERENCES `vehicle_quotations` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `vehicle_quotation_items_ibfk_2` FOREIGN KEY (`product_id`) REFERENCES `vehicle_products` (`id`);

--
-- Constraints for table `vehicle_works`
--
ALTER TABLE `vehicle_works`
  ADD CONSTRAINT `vehicle_works_ibfk_1` FOREIGN KEY (`quotation_id`) REFERENCES `vehicle_quotations` (`id`),
  ADD CONSTRAINT `vehicle_works_ibfk_2` FOREIGN KEY (`driver_id`) REFERENCES `users` (`id`);

--
-- Constraints for table `works`
--
ALTER TABLE `works`
  ADD CONSTRAINT `works_ibfk_1` FOREIGN KEY (`quotation_id`) REFERENCES `quotations` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `works_ibfk_2` FOREIGN KEY (`assigned_staff_id`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `work_employee_assignments`
--
ALTER TABLE `work_employee_assignments`
  ADD CONSTRAINT `work_employee_assignments_ibfk_1` FOREIGN KEY (`work_id`) REFERENCES `vehicle_works` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `work_employee_assignments_ibfk_2` FOREIGN KEY (`employee_id`) REFERENCES `users` (`id`);

--
-- Constraints for table `work_employee_salaries`
--
ALTER TABLE `work_employee_salaries`
  ADD CONSTRAINT `work_employee_salaries_ibfk_1` FOREIGN KEY (`work_id`) REFERENCES `vehicle_works` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `work_employee_salaries_ibfk_2` FOREIGN KEY (`employee_id`) REFERENCES `users` (`id`);

--
-- Constraints for table `work_expenses`
--
ALTER TABLE `work_expenses`
  ADD CONSTRAINT `work_expenses_ibfk_1` FOREIGN KEY (`work_id`) REFERENCES `works` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `work_expenses_ibfk_2` FOREIGN KEY (`staff_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `work_expense_items`
--
ALTER TABLE `work_expense_items`
  ADD CONSTRAINT `work_expense_items_ibfk_1` FOREIGN KEY (`work_id`) REFERENCES `works` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `work_expense_payments`
--
ALTER TABLE `work_expense_payments`
  ADD CONSTRAINT `fk_work_expense_payment_expense` FOREIGN KEY (`work_expense_id`) REFERENCES `work_expenses` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_work_expense_payment_received_by` FOREIGN KEY (`received_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_work_expense_payment_staff` FOREIGN KEY (`staff_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_work_expense_payment_work` FOREIGN KEY (`work_id`) REFERENCES `works` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `work_fabrication_charges`
--
ALTER TABLE `work_fabrication_charges`
  ADD CONSTRAINT `work_fabrication_charges_ibfk_1` FOREIGN KEY (`work_id`) REFERENCES `vehicle_works` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `work_material_items`
--
ALTER TABLE `work_material_items`
  ADD CONSTRAINT `work_material_items_ibfk_1` FOREIGN KEY (`work_id`) REFERENCES `works` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `work_material_items_ibfk_2` FOREIGN KEY (`unit_id`) REFERENCES `units` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
