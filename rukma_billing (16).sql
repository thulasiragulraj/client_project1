-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: May 08, 2026 at 07:06 AM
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

--
-- Dumping data for table `customers`
--

INSERT INTO `customers` (`id`, `name`, `phone`, `email`, `address`, `gstin`, `status`, `created_at`) VALUES
(1, 'thulasi', '8825920268', 'thulasiragulraj@gmail.com', 'subramaniyapuram', '33ABCDE1234F1Z5', 'ACTIVE', '2026-01-22 10:36:30'),
(2, 'ragul', '9360552619', 'sriram8964@mountzion.ac.in', 'water tank', '33ABCDE1234F1Z5', 'ACTIVE', '2026-01-22 10:37:07'),
(3, 'ragul raj', '8965442212', 'ragulraj@gmail.com', 'subramaniyapuram', '33ABCDE1234F1Z5', 'ACTIVE', '2026-04-30 11:32:11');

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

--
-- Dumping data for table `driver_salary_payments`
--

INSERT INTO `driver_salary_payments` (`id`, `work_id`, `driver_id`, `salary_id`, `amount_paid`, `payment_method`, `payment_date`, `notes`, `created_at`) VALUES
(1, 1, 9, 1, 500.00, 'CASH', '2026-04-17 12:30:31', '', '2026-04-17 07:00:31'),
(2, 1, 9, 1, 4500.00, 'CASH', '2026-04-17 15:51:46', '', '2026-04-17 10:21:46');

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

--
-- Dumping data for table `driver_work_expenses`
--

INSERT INTO `driver_work_expenses` (`id`, `work_id`, `driver_id`, `expense_type`, `amount`, `notes`, `created_at`) VALUES
(1, 1, 9, 'DIESEL', 2000.00, 'Fuel refill', '2026-04-16 11:50:00');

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

--
-- Dumping data for table `driver_work_salaries`
--

INSERT INTO `driver_work_salaries` (`id`, `work_id`, `driver_id`, `payment_status`, `created_at`, `base_salary`, `total_expenses`, `total_salary`, `paid_amount`) VALUES
(1, 1, 9, 'PAID', '2026-04-16 12:32:14', 3000.00, 2000.00, 5000.00, 5000.00);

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

--
-- Dumping data for table `employee_salary_payments`
--

INSERT INTO `employee_salary_payments` (`id`, `work_id`, `employee_id`, `salary_id`, `amount_paid`, `payment_method`, `payment_date`, `notes`, `created_at`) VALUES
(2, 1, 10, 1, 500.00, 'CASH', '2026-04-16 15:19:43', 'Advance payment', '2026-04-16 09:49:43'),
(3, 1, 10, 1, 700.00, 'CASH', '2026-04-16 15:20:26', 'Advance payment', '2026-04-16 09:50:26');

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

--
-- Dumping data for table `invoices`
--

INSERT INTO `invoices` (`id`, `invoice_no`, `quotation_id`, `work_id`, `customer_id`, `invoice_date`, `sub_total`, `gst_amount`, `total_amount`, `paid_amount`, `balance_amount`, `status`, `created_at`, `updated_at`) VALUES
(5, 'INV-20260502-0005', NULL, NULL, NULL, '2026-05-02', 7500.00, 1080.00, 8580.00, 0.00, 8580.00, 'OPEN', '2026-05-02 10:31:55', NULL),
(8, 'INV-20260506-0008', 6, 2, 1, '2026-05-06', 20000.00, 3600.00, 23600.00, 0.00, 23600.00, 'OPEN', '2026-05-06 04:53:27', '2026-05-06 10:38:28');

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

--
-- Dumping data for table `invoice_items`
--

INSERT INTO `invoice_items` (`id`, `invoice_id`, `product_id`, `price_per_day`, `gst_percentage`, `total_days`, `amount`, `gst_amount`, `created_at`) VALUES
(1, 5, 2, 1000.00, 18.00, 3, 3000.00, 540.00, '2026-05-02 10:31:55'),
(2, 5, 5, 1500.00, 12.00, 3, 4500.00, 540.00, '2026-05-02 10:31:55'),
(11, 8, 1, 1500.00, 18.00, 5, 7500.00, 1350.00, '2026-05-06 05:08:28'),
(12, 8, 2, 2500.00, 18.00, 5, 12500.00, 2250.00, '2026-05-06 05:08:28');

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

--
-- Dumping data for table `owner_events`
--

INSERT INTO `owner_events` (`id`, `title`, `description`, `event_type`, `start_datetime`, `end_datetime`, `all_day`, `priority`, `related_module`, `related_id`, `location`, `reminder_enabled`, `status`, `completed_at`, `created_by`, `updated_by`, `created_at`, `updated_at`) VALUES
(1, 'Updated Payment Follow-up', 'Customer requested callback', 'FOLLOW_UP', '2026-05-05 11:00:00', '2026-05-05 12:00:00', 0, 'HIGH', 'INVOICE', 12, 'Office', 1, 'PENDING', NULL, 1, 1, '2026-04-26 16:59:54', '2026-04-26 17:24:13');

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

--
-- Dumping data for table `owner_event_reminders`
--

INSERT INTO `owner_event_reminders` (`id`, `event_id`, `remind_before_value`, `remind_before_unit`, `reminder_datetime`, `is_sent`, `sent_at`, `created_at`) VALUES
(3, 1, 1, 'DAYS', '2026-05-04 11:00:00', 1, '2026-04-26 22:50:42', '2026-04-26 17:08:44'),
(4, 1, 15, 'MINUTES', '2026-05-05 10:45:00', 1, '2026-04-26 22:50:42', '2026-04-26 17:08:44');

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

--
-- Dumping data for table `printer_expenses`
--

INSERT INTO `printer_expenses` (`id`, `expense_no`, `printer_id`, `expense_name`, `description`, `qty`, `unit_price`, `total_amount`, `expense_date`, `reference_no`, `created_by`, `created_at`) VALUES
(2, 'EXP2026001', NULL, 'INK', 'Updated Ink Purchase', 4.00, 350.00, 1400.00, '2026-04-29', 'BILL-2001', 1, '2026-04-29 05:50:38');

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

--
-- Dumping data for table `printer_salaries`
--

INSERT INTO `printer_salaries` (`id`, `salary_no`, `printer_id`, `salary_amount`, `bonus_amount`, `deduction_amount`, `final_salary`, `paid_amount`, `balance_amount`, `status`, `notes`, `created_by`, `created_at`) VALUES
(1, 'SAL2026001', 11, 18000.00, 2000.00, 500.00, 19500.00, 7000.00, 12500.00, 'PARTIAL', 'Updated Salary', 1, '2026-04-29 06:11:30');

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

--
-- Dumping data for table `printer_salary_payments`
--

INSERT INTO `printer_salary_payments` (`id`, `salary_id`, `payment_date`, `amount`, `payment_method`, `reference_no`, `notes`, `paid_by`, `created_at`) VALUES
(1, 1, '2026-04-29 11:45:46', 7000.00, 'UPI', 'SAL-UPD-001', 'Updated salary payment', 1, '2026-04-29 06:15:46');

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

--
-- Dumping data for table `print_invoices`
--

INSERT INTO `print_invoices` (`id`, `invoice_no`, `quotation_id`, `customer_id`, `printer_id`, `subtotal`, `tax_amount`, `discount_amount`, `final_total`, `paid_amount`, `balance_amount`, `status`, `print_status`, `due_date`, `notes`, `created_by`, `created_at`) VALUES
(2, 'PINV-20260428091357', 5, 1, 11, 675.00, 100.00, 100.00, 675.00, 475.00, 200.00, 'PARTIAL', 'IN_PROGRESS', '2026-05-10', 'Updated invoice', 1, '2026-04-28 07:13:57'),
(3, 'PINV-20260505132013', 5, 1, 11, 675.00, 100.00, 50.00, 725.00, 0.00, 725.00, 'UNPAID', 'PENDING', NULL, NULL, 12, '2026-05-05 11:20:13');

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

--
-- Dumping data for table `print_invoice_items`
--

INSERT INTO `print_invoice_items` (`id`, `invoice_id`, `product_id`, `variant_id`, `description`, `qty`, `unit_price`, `width`, `height`, `sqft`, `line_total`, `custom_specs`) VALUES
(3, 2, 1, 3, '150 A4 Notices', 150.00, 4.50, NULL, NULL, NULL, 675.00, NULL),
(4, 3, 1, 3, 'Banner Printing Updated', 150.00, 4.50, NULL, NULL, NULL, 675.00, NULL);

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

--
-- Dumping data for table `print_invoice_payments`
--

INSERT INTO `print_invoice_payments` (`id`, `invoice_id`, `payment_date`, `amount`, `payment_method`, `reference_no`, `notes`, `received_by`, `created_at`) VALUES
(1, 2, '2026-04-28 13:16:43', 300.00, 'UPI', 'TXN123', 'Updated payment', 1, '2026-04-28 07:46:43'),
(2, 2, '2026-04-28 13:16:59', 175.00, 'CASH', NULL, 'Advance received', 1, '2026-04-28 07:46:59');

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

--
-- Dumping data for table `print_products`
--

INSERT INTO `print_products` (`id`, `category_id`, `name`, `description`, `pricing_type`, `base_price`, `min_qty`, `is_active`, `created_at`) VALUES
(1, 2, 'Banner Printing Updated', 'Updated Desc', 'PER_UNIT', 150.00, 1, 1, '2026-04-27 07:47:42'),
(2, 2, 'Banner Printing', 'Outdoor Flex Banner', 'PER_UNIT', 100.00, 1, 0, '2026-05-05 06:27:47');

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

--
-- Dumping data for table `print_product_variants`
--

INSERT INTO `print_product_variants` (`id`, `product_id`, `variant_name`, `size_label`, `material`, `color_type`, `extra_price`, `is_active`) VALUES
(3, 1, 'A4 Color Updated', 'A4', 'Glossy', 'COLOR', 25.00, 1),
(4, 1, 'A3 Color Updated', NULL, NULL, NULL, 25.00, 1),
(8, 1, 'New Variant', NULL, NULL, NULL, 30.00, 0),
(9, 2, 'A4 Color', 'A4', 'Glossy', 'COLOR', 25.00, 0);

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

--
-- Dumping data for table `print_quotations`
--

INSERT INTO `print_quotations` (`id`, `quotation_no`, `customer_id`, `printer_id`, `subtotal`, `tax_amount`, `discount_amount`, `final_total`, `valid_until`, `status`, `notes`, `created_by`, `created_at`) VALUES
(5, 'PQ-20260427123013845', 1, 11, 450.00, 100.00, 50.00, 500.00, '2026-05-10', 'CONVERTED', 'Updated note', 11, '2026-04-27 10:30:13');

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

--
-- Dumping data for table `print_quotation_items`
--

INSERT INTO `print_quotation_items` (`id`, `quotation_id`, `product_id`, `variant_id`, `description`, `qty`, `unit_price`, `width`, `height`, `sqft`, `line_total`, `custom_specs`) VALUES
(9, 5, 1, 4, '150 Notices', 150.00, 3.00, NULL, NULL, NULL, 450.00, NULL);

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

--
-- Dumping data for table `products`
--

INSERT INTO `products` (`id`, `product_name`, `product_type`, `location`, `size`, `status`, `created_at`) VALUES
(1, 'main road led board', 'LED', 'Karaikudi', '10x5', 'ACTIVE', '2026-01-22 10:03:50'),
(2, 'highway led display', 'LED', NULL, '12x6', 'ACTIVE', '2026-01-22 10:03:50'),
(3, 'city center led screen', 'LED', NULL, '15x8', 'ACTIVE', '2026-01-22 10:03:50'),
(4, 'airport road led board', 'LED', NULL, '20x10', 'ACTIVE', '2026-01-22 10:03:50'),
(5, 'mall entrance led', 'LED', 'Karaikudi', '8x4', 'ACTIVE', '2026-01-22 10:03:50'),
(6, 'bus stand led board', 'LED', NULL, '14x7', 'ACTIVE', '2026-01-22 10:03:50'),
(7, 'railway station led', 'LED', NULL, '16x9', 'ACTIVE', '2026-01-22 10:03:50'),
(8, 'metro station led', 'LED', NULL, '10x6', 'ACTIVE', '2026-01-22 10:03:50'),
(9, 'stadium led display', 'LED', NULL, '25x12', 'ACTIVE', '2026-01-22 10:03:50'),
(10, 'it park led board', 'LED', NULL, '12x5', 'ACTIVE', '2026-01-22 10:03:50'),
(11, 'anna nagar main road spot', 'PLACE_RENT', 'anna nagar', '10x8', 'ACTIVE', '2026-01-22 10:03:50'),
(12, 'tnagar signal junction', 'PLACE_RENT', 'tnagar', '8x6', 'ACTIVE', '2026-01-22 10:03:50'),
(13, 'velachery main road spot', 'PLACE_RENT', 'velachery', '12x8', 'ACTIVE', '2026-01-22 10:03:50'),
(14, 'adyar bus stop space', 'PLACE_RENT', 'adyar', '9x6', 'ACTIVE', '2026-01-22 10:03:50'),
(15, 'guindy industrial area', 'PLACE_RENT', 'guindy', '14x10', 'ACTIVE', '2026-01-22 10:03:50'),
(16, 'omr it corridor spot', 'PLACE_RENT', 'omr', '20x12', 'ACTIVE', '2026-01-22 10:03:50'),
(17, 'egmore junction place', 'PLACE_RENT', 'egmore', '8x5', 'ACTIVE', '2026-01-22 10:03:50'),
(18, 'parrys corner space', 'PLACE_RENT', 'parrys', '10x7', 'ACTIVE', '2026-01-22 10:03:50'),
(19, 'chrompet main road', 'PLACE_RENT', 'chrompet', '12x9', 'ACTIVE', '2026-01-22 10:03:50'),
(20, 'tambaram junction', 'PLACE_RENT', 'tambaram', '15x10', 'ACTIVE', '2026-01-22 10:03:50'),
(21, 'porur main road spot', 'PLACE_RENT', 'porur', '11x8', 'ACTIVE', '2026-01-22 10:03:50'),
(22, 'madipakkam signal', 'PLACE_RENT', 'madipakkam', '9x6', 'ACTIVE', '2026-01-22 10:03:50'),
(23, 'nungambakkam high street', 'PLACE_RENT', 'nungambakkam', '10x7', 'ACTIVE', '2026-01-22 10:03:50'),
(24, 'ashok nagar metro spot', 'PLACE_RENT', 'ashok nagar', '8x6', 'ACTIVE', '2026-01-22 10:03:50'),
(25, 'koyambedu market area', 'PLACE_RENT', 'koyambedu', '18x12', 'ACTIVE', '2026-01-22 10:03:50'),
(26, 'saidapet junction', 'PLACE_RENT', 'saidapet', '9x7', 'ACTIVE', '2026-01-22 10:03:50'),
(27, 'triplicane main road', 'PLACE_RENT', 'triplicane', '10x6', 'ACTIVE', '2026-01-22 10:03:50'),
(28, 'mylapore temple street', 'PLACE_RENT', 'mylapore', '8x5', 'ACTIVE', '2026-01-22 10:03:50'),
(29, 'perambur bus depot', 'PLACE_RENT', 'perambur', '14x9', 'ACTIVE', '2026-01-22 10:03:50'),
(30, 'ambattur industrial estate', 'PLACE_RENT', 'ambattur', '20x15', 'ACTIVE', '2026-01-22 10:03:50'),
(31, 'karaikudi new busstand', 'PLACE_RENT', 'new busstand bakery staircase', '10x12', 'ACTIVE', '2026-04-07 05:30:41');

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

--
-- Dumping data for table `product_bookings`
--

INSERT INTO `product_bookings` (`id`, `product_id`, `invoice_id`, `from_date`, `to_date`, `status`, `created_at`) VALUES
(1, 3, NULL, '2026-02-02', '2026-02-05', 'BOOKED', '2026-01-23 10:43:10'),
(2, 2, NULL, '2026-02-01', '2026-02-05', 'CANCELLED', '2026-01-23 10:54:01'),
(18, 1, 8, '2026-05-06', '2026-05-10', 'BOOKED', '2026-05-06 05:08:28'),
(19, 2, 8, '2026-05-06', '2026-05-10', 'BOOKED', '2026-05-06 05:08:28');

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

--
-- Dumping data for table `quotations`
--

INSERT INTO `quotations` (`id`, `quotation_no`, `customer_id`, `from_date`, `to_date`, `total_days`, `sub_total`, `gst_amount`, `grand_total`, `status`, `created_at`, `sent_at`, `updated_at`) VALUES
(1, 'QT1769079163', 1, '2026-02-01', '2026-02-05', 5, 10000.00, 1800.00, 11800.00, 'APPROVED', '2026-01-22 10:52:43', '2026-01-23 12:07:09', NULL),
(2, 'QT1769079276', 1, '2026-02-02', '2026-02-05', 4, 12000.00, 2160.00, 14160.00, 'APPROVED', '2026-01-22 10:54:36', '2026-01-23 12:06:23', NULL),
(3, 'QT1769082916', 1, '2026-02-01', '2026-02-05', 5, 15000.00, 2700.00, 17700.00, 'DRAFT', '2026-01-22 11:55:16', NULL, NULL),
(4, 'QT1769149015', 2, '2026-02-01', '2026-02-05', 5, 15000.00, 2700.00, 17700.00, 'REJECTED', '2026-01-23 06:16:55', NULL, NULL),
(5, 'QT1769247567', 2, '2026-02-01', '2026-02-05', 5, 11000.00, 1980.00, 12980.00, 'APPROVED', '2026-01-24 09:39:27', NULL, NULL),
(6, 'QT1775541750', 1, '2026-05-06', '2026-05-10', 3, 2400.00, 378.00, 2778.00, 'APPROVED', '2026-04-07 06:02:30', '2026-04-07 11:48:28', '2026-05-06 05:08:28'),
(7, 'QT1775545577', 1, '2026-04-10', '2026-04-12', 3, 2400.00, 378.00, 2778.00, 'APPROVED', '2026-04-07 07:06:17', NULL, NULL);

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

--
-- Dumping data for table `quotation_items`
--

INSERT INTO `quotation_items` (`id`, `quotation_id`, `product_id`, `price_per_day`, `gst_percentage`, `total_days`, `amount`, `gst_amount`) VALUES
(1, 1, 2, 2000.00, 0.00, 5, 10000.00, 0.00),
(2, 2, 3, 3000.00, 0.00, 4, 12000.00, 0.00),
(3, 3, 3, 3000.00, 0.00, 5, 15000.00, 0.00),
(4, 4, 3, 3000.00, 0.00, 5, 15000.00, 0.00),
(5, 5, 10, 2200.00, 0.00, 5, 11000.00, 0.00),
(6, 6, 2, 500.00, 0.00, 3, 1500.00, 0.00),
(7, 6, 3, 300.00, 0.00, 3, 900.00, 0.00),
(8, 7, 5, 500.00, 18.00, 3, 1500.00, 270.00),
(9, 7, 4, 300.00, 12.00, 3, 900.00, 108.00);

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
(3, 'kumar', 'kumar123', 'kumar@gmail.com', '9800043210', '$2y$10$BmrYHHcq0T1DaAoHTIetruVPlGS6QbjwRARzOCRkCZFrd4MusH686', 'STAFF', 'ACTIVE', '2026-04-08 05:48:50'),
(4, 'manoj', 'manoj', 'manoj@gmail.com', '9800040210', '$2y$10$KTt8C6SjoVZz1FCyLCdbueOBdclK7AsnUsukqB9kzaRQB5sRNHOe6', 'STAFF', 'ACTIVE', '2026-04-08 07:31:52'),
(5, 'sanjay', 'sanjay', 'sanjay@gmail.com', '9800040200', '$2y$10$HNQMqTngD96dxsBIErndru4VEd8mxvB7oT1IhqWV7KO3/ru7JxaYm', 'STAFF', 'ACTIVE', '2026-04-08 07:35:12'),
(6, 'sanjay1', 'sanjay1_', 'sanjay1@gmail.com', '9800000200', '$2y$10$5tAOPCUUyLi9claFdtLKxONvze3X2aE4ofoVH9WxoXzayVGkwRauq', 'STAFF', 'ACTIVE', '2026-04-08 07:36:04'),
(7, 'sanjay2', 'sanjay2_123', 'sanjay2@gmail.com', '9801000200', '$2y$10$sfy4qs7cFZlHS8XQIh/fHegEv9ltUfTVa5vkpkVhDF89YcjzNNMcG', 'STAFF', 'ACTIVE', '2026-04-08 07:36:56'),
(8, 'bala', 'bala', 'bala@gmail.com', '8900556633', '$2y$10$ebyGuzIgXptS2crTDC/iHeA7fZ/f7Q9tETsXwbz1R7WIQlp8BQmWG', 'STAFF', 'ACTIVE', '2026-04-08 07:44:53'),
(9, 'Ravi Kumar', 'ravi_kumar', 'ravi@gmail.com', '9872223210', '$2y$10$15RPgVg1BBaUQ989N0keje8fcEURIcsC/aK/vHBXRKR/Pnw7Rf62q', 'DRIVER', 'ACTIVE', '2026-04-13 07:15:46'),
(10, 'sunil Kumar', 'sunil_kumar', 'sunil@gmail.com', '9072223210', '$2y$10$oOFRtyX0H3CQ7kyk8z8B8uljK1xNmKnSB0Fh5BMjUNRKzZQF4qX66', 'EMPLOYEE', 'ACTIVE', '2026-04-13 07:25:06'),
(11, 'printer1', 'printer1', 'printer1@gmail.com', '9062223210', '$2y$10$42qE5BFXRUHdASW/ePAxcOS.AG4NyAnfYZJXHbPwXY/LgNEwt4L8e', 'PRINTER', 'ACTIVE', '2026-04-27 06:14:48'),
(12, 'printers', 'printer_1', 'printer2@gmail.com', '9865456754', '$2y$10$6gdCPhxsDW3aOfa7ERjK/Oy.uZkaR7bteNgKXbmL.NAj/zhjvR71q', 'PRINTER', 'ACTIVE', '2026-04-30 11:09:06'),
(13, 'siva menan', 'siva', 'siva@gmail.com', '8790554489', '$2y$10$lwcB2qAzUY700aPmDsYzXuwgcStgfDGKeggxYTAe4tyiPGz/0TLhq', 'STAFF', 'ACTIVE', '2026-04-30 11:19:44');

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

--
-- Dumping data for table `vehicles`
--

INSERT INTO `vehicles` (`id`, `vehicle_number`, `vehicle_name`, `status`, `created_at`) VALUES
(1, 'TN 38 AB 1234', 'Tata Lorry', 'ACTIVE', '2026-04-15 06:09:25'),
(2, 'TN 37 AB 1234', 'Ashok Leyland Truck', 'INACTIVE', '2026-04-15 06:17:55');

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

--
-- Dumping data for table `vehicle_invoices`
--

INSERT INTO `vehicle_invoices` (`id`, `work_id`, `customer_id`, `from_date`, `to_date`, `total_days`, `subtotal`, `fabrication_amount`, `discount_amount`, `tax_amount`, `final_total`, `paid_amount`, `balance_amount`, `status`, `notes`, `created_by`, `updated_by`, `created_at`, `updated_at`) VALUES
(2, 1, 1, '2026-04-18', '2026-04-22', 5, 17500.00, 3200.00, 0.00, 750.00, 21450.00, 3300.00, 18150.00, 'PARTIAL', 'Updated Invoice', 1, 1, '2026-04-25 11:26:03', '2026-04-25 12:29:16');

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

--
-- Dumping data for table `vehicle_invoice_items`
--

INSERT INTO `vehicle_invoice_items` (`id`, `invoice_id`, `item_type`, `vehicle_id`, `product_id`, `description`, `rent_per_day`, `qty`, `km_limit`, `actual_km`, `extra_km`, `extra_km_rate`, `extra_km_amount`, `line_subtotal`, `total`, `sort_order`, `created_at`, `updated_at`) VALUES
(5, 2, 'VEHICLE', 1, NULL, 'Truck', 2500.00, 1, 100, 150, 50, 20.00, 1000.00, 12500.00, 13500.00, 1, '2026-04-25 12:10:07', NULL),
(6, 2, 'PRODUCT', NULL, 2, 'LED Wall', 800.00, 1, 0, 0, 0, 0.00, 0.00, 4000.00, 4000.00, 2, '2026-04-25 12:10:07', NULL);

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

--
-- Dumping data for table `vehicle_invoice_payments`
--

INSERT INTO `vehicle_invoice_payments` (`id`, `invoice_id`, `payment_date`, `amount`, `payment_method`, `reference_no`, `notes`, `received_by`, `created_at`, `updated_at`) VALUES
(1, 2, '2026-04-25 17:06:04', 300.00, 'UPI', NULL, 'Updated payment', 1, '2026-04-25 11:36:04', '2026-04-25 12:29:16'),
(2, 2, '2026-04-25 17:07:00', 3000.00, 'CASH', NULL, 'Advance Payment', 1, '2026-04-25 11:37:00', NULL);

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

--
-- Dumping data for table `vehicle_products`
--

INSERT INTO `vehicle_products` (`id`, `name`, `category`, `description`, `status`, `created_at`) VALUES
(1, 'Updated LED Ad', 'LED', 'Scrolling LED display advertisement on vehicle', 'ACTIVE', '2026-04-13 11:27:08'),
(2, 'LED Advertisement', 'LED', 'Scrolling LED display advertisement on vehicle', 'INACTIVE', '2026-04-15 04:52:05');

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

--
-- Dumping data for table `vehicle_quotations`
--

INSERT INTO `vehicle_quotations` (`id`, `customer_id`, `from_date`, `to_date`, `total_days`, `total_amount`, `status`, `created_at`) VALUES
(1, 1, '2026-04-20', '2026-04-22', 3, 8500.00, 'DRAFT', '2026-04-15 07:10:53'),
(2, 1, '2026-04-15', '2026-04-17', 3, 9500.00, 'APPROVED', '2026-04-15 07:16:57'),
(5, 1, '2026-04-18', '2026-04-20', 3, 9500.00, 'APPROVED', '2026-04-15 07:27:06');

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

--
-- Dumping data for table `vehicle_quotation_items`
--

INSERT INTO `vehicle_quotation_items` (`id`, `quotation_id`, `type`, `product_id`, `vehicle_id`, `description`, `price_per_day`, `no_of_days`, `km_limit`, `extra_km`, `extra_km_charge`, `total`) VALUES
(3, 2, 'VEHICLE', NULL, 2, 'Truck', 2000.00, 3, 50, 0, 2000.00, 8000.00),
(4, 2, 'PRODUCT', 2, NULL, 'LED Screen', 500.00, 3, 50, 0, 0.00, 1500.00),
(6, 5, 'VEHICLE', NULL, 1, 'Truck', 2000.00, 3, 50, 20, 2000.00, 8000.00),
(7, 5, 'PRODUCT', 1, NULL, 'LED Screen', 500.00, 3, 50, 0, 0.00, 1500.00),
(8, 1, 'VEHICLE', NULL, 1, NULL, 2000.00, 3, 50, 10, 1000.00, 7000.00),
(9, 1, 'PRODUCT', 1, NULL, NULL, 500.00, 3, 50, 0, 0.00, 1500.00);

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

--
-- Dumping data for table `vehicle_works`
--

INSERT INTO `vehicle_works` (`id`, `quotation_id`, `driver_id`, `start_date`, `end_date`, `actual_km`, `status`, `created_at`, `start_km`, `end_km`) VALUES
(1, 5, 9, '2026-04-18', '2026-04-20', 150, 'COMPLETED', '2026-04-16 06:05:03', 10500, 10650),
(2, 2, 9, '2026-04-15', '2026-04-17', 0, 'ASSIGNED', '2026-05-07 06:43:37', 0, 0);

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

--
-- Dumping data for table `works`
--

INSERT INTO `works` (`id`, `quotation_id`, `work_name`, `description`, `assigned_staff_id`, `work_location`, `status`, `notes`, `created_at`, `updated_at`) VALUES
(1, 7, 'Board Setup', '', NULL, 'Chennai', 'PENDING', '', '2026-04-08 09:08:31', '2026-04-08 09:08:31'),
(2, 6, 'Board Setup', 'customer need it now', 8, 'Chennai', 'COMPLETED', 'ready to start work', '2026-04-08 09:10:30', '2026-05-02 11:51:10');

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

--
-- Dumping data for table `work_expenses`
--

INSERT INTO `work_expenses` (`id`, `work_id`, `staff_id`, `salary_amount`, `extra_expense`, `paid_amount`, `balance_amount`, `payment_status`, `extra_expense_description`, `created_at`, `updated_at`) VALUES
(3, 2, 8, 15000.00, 250.00, 10250.00, 5000.00, 'PARTIAL', NULL, '2026-04-30 05:48:22', '2026-04-30 10:23:57');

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

--
-- Dumping data for table `work_expense_payments`
--

INSERT INTO `work_expense_payments` (`id`, `work_expense_id`, `work_id`, `staff_id`, `amount_paid`, `payment_method`, `reference_no`, `notes`, `payment_date`, `received_by`, `created_at`) VALUES
(1, 3, 2, 8, 7500.00, 'CASH', 'SALPAY-001', 'Advance salary payment for staff', '2026-04-30 15:30:00', 1, '2026-04-30 06:45:54'),
(2, 3, 2, 8, 2500.00, 'CASH', 'SALPAY-001', 'Advance salary payment for staff', '2026-04-30 15:30:00', 1, '2026-04-30 06:46:28'),
(3, 3, 2, 8, 250.00, 'CASH', 'SALPAY-001', 'Advance salary payment for staff', '2026-04-30 15:30:00', 1, '2026-04-30 06:48:47');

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
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `driver_salary_payments`
--
ALTER TABLE `driver_salary_payments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `driver_work_expenses`
--
ALTER TABLE `driver_work_expenses`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `driver_work_salaries`
--
ALTER TABLE `driver_work_salaries`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `employee_salary_payments`
--
ALTER TABLE `employee_salary_payments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `invoices`
--
ALTER TABLE `invoices`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `invoice_items`
--
ALTER TABLE `invoice_items`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=13;

--
-- AUTO_INCREMENT for table `owner_events`
--
ALTER TABLE `owner_events`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `owner_event_reminders`
--
ALTER TABLE `owner_event_reminders`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `payments`
--
ALTER TABLE `payments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `printer_expenses`
--
ALTER TABLE `printer_expenses`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `printer_salaries`
--
ALTER TABLE `printer_salaries`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `printer_salary_payments`
--
ALTER TABLE `printer_salary_payments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `print_categories`
--
ALTER TABLE `print_categories`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=22;

--
-- AUTO_INCREMENT for table `print_invoices`
--
ALTER TABLE `print_invoices`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `print_invoice_items`
--
ALTER TABLE `print_invoice_items`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `print_invoice_payments`
--
ALTER TABLE `print_invoice_payments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `print_products`
--
ALTER TABLE `print_products`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `print_product_variants`
--
ALTER TABLE `print_product_variants`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT for table `print_quotations`
--
ALTER TABLE `print_quotations`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `print_quotation_items`
--
ALTER TABLE `print_quotation_items`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT for table `products`
--
ALTER TABLE `products`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=32;

--
-- AUTO_INCREMENT for table `product_bookings`
--
ALTER TABLE `product_bookings`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=20;

--
-- AUTO_INCREMENT for table `quotations`
--
ALTER TABLE `quotations`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `quotation_items`
--
ALTER TABLE `quotation_items`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT for table `units`
--
ALTER TABLE `units`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=14;

--
-- AUTO_INCREMENT for table `vehicles`
--
ALTER TABLE `vehicles`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `vehicle_invoices`
--
ALTER TABLE `vehicle_invoices`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `vehicle_invoice_items`
--
ALTER TABLE `vehicle_invoice_items`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `vehicle_invoice_payments`
--
ALTER TABLE `vehicle_invoice_payments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `vehicle_products`
--
ALTER TABLE `vehicle_products`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `vehicle_quotations`
--
ALTER TABLE `vehicle_quotations`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `vehicle_quotation_items`
--
ALTER TABLE `vehicle_quotation_items`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT for table `vehicle_works`
--
ALTER TABLE `vehicle_works`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `works`
--
ALTER TABLE `works`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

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
