-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1:3306
-- Generation Time: Dec 09, 2026 at 12:58 PM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.0.30

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `ai_freelance_platform`
--

DELIMITER $$
--
-- Procedures
--
CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_AddSkill` (IN `p_skill_name` VARCHAR(100), IN `p_ai_domain` VARCHAR(50), IN `p_description` VARCHAR(255))   BEGIN
    INSERT INTO ai_skills (skill_name, ai_domain, description)
    VALUES (p_skill_name, p_ai_domain, p_description);
END$$

CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_DisplayAllProjects` ()   BEGIN
    SELECT
        p.project_id,
        p.title,
        COALESCE(c.organization_name, u.full_name) AS client_name,
        p.budget,
        p.deadline,
        p.project_status
    FROM projects p
    JOIN clients c ON p.client_id = c.client_id
    JOIN users u ON c.client_id = u.user_id;
END$$

CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_GetProjectsByMinBudget` (IN `p_min_budget` DECIMAL(10,2))   BEGIN
    SELECT
        project_id,
        title,
        budget,
        deadline,
        project_status
    FROM projects
    WHERE budget >= p_min_budget;
END$$

--
-- Functions
--
CREATE DEFINER=`root`@`localhost` FUNCTION `fn_CalculateNetPayout` (`p_amount` DECIMAL(10,2), `p_fee` DECIMAL(10,2)) RETURNS DECIMAL(10,2) DETERMINISTIC BEGIN
    DECLARE v_net DECIMAL(10, 2);
    SET v_net = IFNULL(p_amount, 0.00) - IFNULL(p_fee, 0.00);
    IF v_net < 0.00 THEN
        SET v_net = 0.00;
    END IF;
    RETURN v_net;
END$$

CREATE DEFINER=`root`@`localhost` FUNCTION `fn_FreelancerAvgRating` (`p_freelancer_id` INT) RETURNS DECIMAL(3,2) READS SQL DATA BEGIN
    DECLARE v_avg DECIMAL(3, 2);

    SELECT IFNULL(ROUND(AVG(rating), 2), 0.00)
    INTO v_avg
    FROM reviews
    WHERE reviewee_id = p_freelancer_id;

    RETURN v_avg;
END$$

DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `ai_services`
--

CREATE TABLE `ai_services` (
  `service_id` int(11) NOT NULL,
  `freelancer_id` int(11) NOT NULL,
  `service_title` varchar(150) NOT NULL,
  `ai_domain` enum('Machine Learning','Deep Learning','NLP','Computer Vision','Generative AI','Data Analytics') NOT NULL,
  `description` text NOT NULL,
  `base_price` decimal(10,2) NOT NULL,
  `delivery_days` int(11) NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ;

--
-- Dumping data for table `ai_services`
--

INSERT INTO `ai_services` (`service_id`, `freelancer_id`, `service_title`, `ai_domain`, `description`, `base_price`, `delivery_days`, `is_active`, `created_at`) VALUES
(1, 1, 'Customer Churn & Risk Prediction Model', 'Machine Learning', 'End-to-end training, evaluation, and feature importance report.', 650.00, 10, 1, '2026-12-08 18:26:11'),
(2, 2, 'Customer Support Ticket Classifier & Bot', 'NLP', 'Automated intent routing and sentiment tagging for support teams.', 800.00, 14, 1, '2026-12-08 18:26:11'),
(3, 3, 'Shelf & Packaging Visual Defect Detector', 'Computer Vision', 'Custom object detection pipeline for retail and factory images.', 1100.00, 15, 1, '2026-12-08 18:26:11'),
(4, 4, 'Private Knowledge Base RAG Assistant', 'Generative AI', 'Document indexing, semantic retrieval, and citation-backed Q&A.', 1250.00, 12, 1, '2026-12-08 18:26:11'),
(5, 5, 'Sales & Revenue Analytics Dashboard', 'Data Analytics', 'Interactive reporting views and KPI trend analysis.', 500.00, 7, 1, '2026-12-08 18:26:11'),
(6, 6, 'Energy & Demand Time-Series Forecast', 'Deep Learning', 'Multi-horizon forecasting with error metrics and baselines.', 900.00, 12, 1, '2026-12-08 18:26:11'),
(7, 7, 'ML Model API & Monitoring Setup', 'Machine Learning', 'Containerized inference endpoint with basic drift checks.', 850.00, 8, 1, '2026-12-08 18:26:11'),
(8, 8, 'Automated Invoice & Receipt OCR Pipeline', 'Computer Vision', 'Structured JSON/table extraction from scanned receipts.', 550.00, 7, 1, '2026-12-08 18:26:11'),
(9, 9, 'Customer Segmentation & Retention Study', 'Data Analytics', 'Behavioral clustering and retention opportunity breakdown.', 480.00, 6, 1, '2026-12-08 18:26:11'),
(10, 10, 'Multimodal Product Tagging Prototype', 'Generative AI', 'Automated attribute tagging for visual catalogs.', 950.00, 10, 0, '2026-12-08 18:26:11'),
(11, 2, 'Document Summarization & Entity Extractor', 'NLP', 'Key entity and summary extraction for long reports.', 700.00, 9, 1, '2026-12-08 18:26:11');

-- --------------------------------------------------------

--
-- Table structure for table `ai_skills`
--

CREATE TABLE `ai_skills` (
  `skill_id` int(11) NOT NULL,
  `skill_name` varchar(100) NOT NULL,
  `ai_domain` enum('Machine Learning','Deep Learning','NLP','Computer Vision','Generative AI','Data Analytics') NOT NULL,
  `description` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `ai_skills`
--

INSERT INTO `ai_skills` (`skill_id`, `skill_name`, `ai_domain`, `description`) VALUES
(1, 'Scikit-Learn & XGBoost', 'Machine Learning', 'Gradient boosting, classification, and regression modeling'),
(2, 'PyTorch Neural Networks', 'Deep Learning', 'Custom neural architectures, CNNs, and sequence models'),
(3, 'Retrieval-Augmented Generation (RAG)', 'Generative AI', 'Vector search grounding and LLM response pipelines'),
(4, 'YOLOv8 Object Detection', 'Computer Vision', 'Real-time visual detection and bounding-box tracking'),
(5, 'Named Entity Recognition (NER)', 'NLP', 'Extracting structured entities from unstructured text'),
(6, 'SQL & PowerBI Analytics', 'Data Analytics', 'Analytical querying, cohort metrics, and business dashboards'),
(7, 'Time-Series Forecasting', 'Data Analytics', 'Demand, load, and sales forecasting models'),
(8, 'Prompt Engineering & LLM Evaluation', 'Generative AI', 'Structured prompting, guardrails, and accuracy benchmarking'),
(9, 'Optical Character Recognition (OCR)', 'Computer Vision', 'Extracting text from scanned documents and images'),
(10, 'Sentiment & Intent Analysis', 'NLP', 'Classifying customer feedback, reviews, and support tickets'),
(11, 'Anomaly Detection', 'Machine Learning', 'Detecting fraud, sensor faults, and unusual transactions'),
(12, 'Transformer Fine-Tuning', 'Deep Learning', 'Adapting pretrained language and vision backbones');

-- --------------------------------------------------------

--
-- Table structure for table `clients`
--

CREATE TABLE `clients` (
  `client_id` int(11) NOT NULL,
  `client_type` enum('Individual','Organization') NOT NULL,
  `organization_name` varchar(150) DEFAULT NULL,
  `industry` varchar(100) DEFAULT NULL,
  `country` varchar(80) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `clients`
--

INSERT INTO `clients` (`client_id`, `client_type`, `organization_name`, `industry`, `country`) VALUES
(11, 'Organization', 'Lanka FinTech Labs', 'Financial Services', 'Sri Lanka'),
(12, 'Organization', 'Ceylon Retail Group', 'Retail & E-Commerce', 'Sri Lanka'),
(13, 'Organization', 'Helix Health Systems', 'Healthcare', 'Singapore'),
(14, 'Individual', NULL, 'EdTech & Research', 'Sri Lanka'),
(15, 'Individual', NULL, 'Digital Marketing', 'United Kingdom'),
(16, 'Organization', 'GreenGrid Energy', 'Renewable Energy', 'Sri Lanka'),
(17, 'Organization', 'Horizon Logistics', 'Supply Chain & Logistics', 'UAE'),
(18, 'Individual', NULL, 'FinTech Startup', 'Australia'),
(19, 'Organization', 'Southern Agro Tech', 'Agriculture & IoT', 'Sri Lanka'),
(20, 'Organization', 'Metro Media Digital', 'Media & Publishing', 'Sri Lanka');

-- --------------------------------------------------------

--
-- Table structure for table `disputes`
--

CREATE TABLE `disputes` (
  `dispute_id` int(11) NOT NULL,
  `assignment_id` int(11) NOT NULL,
  `raised_by` int(11) NOT NULL,
  `resolved_by` int(11) DEFAULT NULL,
  `reason` text NOT NULL,
  `resolution_notes` text DEFAULT NULL,
  `dispute_status` enum('Open','Under Review','Resolved') NOT NULL DEFAULT 'Open',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `disputes`
--

INSERT INTO `disputes` (`dispute_id`, `assignment_id`, `raised_by`, `resolved_by`, `reason`, `resolution_notes`, `dispute_status`, `created_at`) VALUES
(1, 8, 11, 21, 'Dataset schema mismatch delayed initial model training.', 'Clarified column mapping and extended milestone window.', 'Open', '2026-12-08 18:26:11'),
(2, 1, 3, 21, 'Sample lighting variations differed from production images.', 'Added augmented test samples to evaluation set.', 'Under Review', '2026-12-08 18:26:11'),
(3, 2, 13, 22, 'Clarification needed on handling rare abbreviation edge cases.', 'Documented fallback rule for rare clinical abbreviations.', 'Resolved', '2026-12-08 18:26:11'),
(4, 4, 6, 21, 'Missing historical meter readings for one regional feeder.', 'Supplied interpolated baseline series from archive.', 'Resolved', '2026-12-08 18:26:11'),
(5, 6, 4, 22, 'Revision request exceeded initial draft count.', 'Agreed on one extra revision pass.', 'Resolved', '2026-12-08 18:26:11'),
(6, 7, 5, 21, 'Delayed export of shipping transit logs.', 'Provided CSV export from logistics portal.', 'Resolved', '2026-12-08 18:26:11'),
(7, 9, 14, 22, 'PDF scan quality low on two reference chapters.', 'Replaced with higher-resolution source files.', 'Resolved', '2026-12-08 18:26:11'),
(8, 10, 17, 21, 'Additional region filter requested mid-task.', 'Scoped as a follow-up enhancement.', 'Resolved', '2026-12-08 18:26:11'),
(9, 3, 15, 22, 'Timezone overlap for final walkthrough.', 'Completed walkthrough via recorded summary.', 'Resolved', '2026-12-08 18:26:11'),
(10, 5, 18, 21, 'Requested custom field order in output table.', 'Updated export mapping and verified output.', 'Resolved', '2026-12-08 18:26:11');

-- --------------------------------------------------------

--
-- Table structure for table `freelancers`
--

CREATE TABLE `freelancers` (
  `freelancer_id` int(11) NOT NULL,
  `headline` varchar(150) NOT NULL,
  `bio` text DEFAULT NULL,
  `hourly_rate` decimal(10,2) NOT NULL,
  `experience_years` int(11) NOT NULL DEFAULT 0,
  `availability_status` enum('Available','Busy','Unavailable') NOT NULL DEFAULT 'Available'
) ;

--
-- Dumping data for table `freelancers`
--

INSERT INTO `freelancers` (`freelancer_id`, `headline`, `bio`, `hourly_rate`, `experience_years`, `availability_status`) VALUES
(1, 'Machine Learning & Predictive Modeling Engineer', 'Builds tabular ML pipelines, credit scoring models, and churn predictors.', 35.00, 4, 'Available'),
(2, 'NLP & Conversational AI Specialist', 'Develops domain chatbots, text classifiers, and summarization tools.', 40.00, 5, 'Available'),
(3, 'Computer Vision & Image Inspection Engineer', 'Specializes in object detection, quality inspection, and OCR pipelines.', 42.00, 4, 'Busy'),
(4, 'Generative AI & RAG Architect', 'Designs retrieval-augmented generation workflows and LLM evaluation suites.', 50.00, 3, 'Available'),
(5, 'Data Analytics & BI Visualization Specialist', 'Turns raw operational datasets into forecasting models and KPI dashboards.', 30.00, 3, 'Available'),
(6, 'Deep Learning & Time-Series Researcher', 'Focuses on neural forecasting, anomaly detection, and model tuning.', 38.00, 4, 'Available'),
(7, 'Applied ML & MLOps Developer', 'Packages ML models into reliable APIs with drift monitoring.', 45.00, 5, 'Available'),
(8, 'Document AI & OCR Specialist', 'Automates invoice, receipt, and prescription text extraction.', 32.00, 2, 'Available'),
(9, 'Customer Analytics & Segmentation Consultant', 'Builds cohort analysis, RFM models, and recommendation engines.', 28.00, 3, 'Available'),
(10, 'Multimodal & Vision-Language Engineer', 'Works on visual search, captioning, and video analytics.', 46.00, 4, 'Unavailable');

-- --------------------------------------------------------

--
-- Table structure for table `freelancer_skills`
--

CREATE TABLE `freelancer_skills` (
  `freelancer_id` int(11) NOT NULL,
  `skill_id` int(11) NOT NULL,
  `proficiency_level` enum('Beginner','Intermediate','Expert') NOT NULL DEFAULT 'Intermediate',
  `years_used` int(11) NOT NULL DEFAULT 1
) ;

--
-- Dumping data for table `freelancer_skills`
--

INSERT INTO `freelancer_skills` (`freelancer_id`, `skill_id`, `proficiency_level`, `years_used`) VALUES
(1, 1, 'Expert', 4),
(1, 11, 'Intermediate', 3),
(2, 5, 'Expert', 4),
(2, 10, 'Expert', 5),
(3, 4, 'Expert', 4),
(3, 9, 'Intermediate', 3),
(4, 3, 'Expert', 3),
(4, 8, 'Expert', 3),
(5, 6, 'Expert', 3),
(5, 7, 'Intermediate', 2),
(6, 2, 'Expert', 4),
(6, 7, 'Expert', 4),
(7, 1, 'Expert', 5),
(8, 9, 'Expert', 2);

-- --------------------------------------------------------

--
-- Table structure for table `payments`
--

CREATE TABLE `payments` (
  `payment_id` int(11) NOT NULL,
  `assignment_id` int(11) NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `platform_fee` decimal(10,2) NOT NULL DEFAULT 0.00,
  `payment_method` enum('Credit Card','Bank Transfer','PayPal','Escrow Wallet') NOT NULL,
  `payment_status` enum('Pending','Completed','Failed','Refunded') NOT NULL DEFAULT 'Pending',
  `payment_date` timestamp NOT NULL DEFAULT current_timestamp()
) ;

--
-- Dumping data for table `payments`
--

INSERT INTO `payments` (`payment_id`, `assignment_id`, `amount`, `platform_fee`, `payment_method`, `payment_status`, `payment_date`) VALUES
(1, 1, 1175.00, 117.50, 'Bank Transfer', 'Completed', '2026-12-08 18:26:11'),
(2, 2, 1025.00, 102.50, 'Escrow Wallet', 'Completed', '2026-12-08 18:26:11'),
(3, 3, 700.00, 70.00, 'Credit Card', 'Completed', '2026-12-08 18:26:11'),
(4, 4, 1075.00, 107.50, 'Bank Transfer', 'Completed', '2026-12-08 18:26:11'),
(5, 5, 900.00, 90.00, 'PayPal', 'Completed', '2026-12-08 18:26:11'),
(6, 6, 675.00, 67.50, 'Escrow Wallet', 'Completed', '2026-12-08 18:26:11'),
(7, 7, 850.00, 85.00, 'Credit Card', 'Completed', '2026-12-08 18:26:11'),
(8, 8, 500.00, 50.00, 'Escrow Wallet', 'Pending', '2026-12-08 18:26:11'),
(9, 9, 575.00, 57.50, 'Bank Transfer', 'Pending', '2026-12-08 18:26:11'),
(10, 10, 750.00, 75.00, 'Credit Card', 'Completed', '2026-12-08 18:26:11'),
(11, 1, 1175.00, 117.50, 'Bank Transfer', 'Pending', '2026-12-08 18:26:11');

--
-- Triggers `payments`
--
DELIMITER $$
CREATE TRIGGER `trg_BeforeInsert_Payment` BEFORE INSERT ON `payments` FOR EACH ROW BEGIN
    IF NEW.platform_fee IS NULL OR NEW.platform_fee = 0.00 THEN
        SET NEW.platform_fee = ROUND(NEW.amount * 0.10, 2);
    END IF;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `projects`
--

CREATE TABLE `projects` (
  `project_id` int(11) NOT NULL,
  `client_id` int(11) NOT NULL,
  `title` varchar(150) NOT NULL,
  `description` text NOT NULL,
  `budget` decimal(10,2) NOT NULL,
  `deadline` date NOT NULL,
  `project_status` enum('Open','In Progress','Completed','Cancelled') NOT NULL DEFAULT 'Open',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ;

--
-- Dumping data for table `projects`
--

INSERT INTO `projects` (`project_id`, `client_id`, `title`, `description`, `budget`, `deadline`, `project_status`, `created_at`) VALUES
(1, 11, 'Fraudulent Transaction Screening Model', 'Flag high-risk card and transfer transactions using historical patterns.', 1800.00, '2026-12-28', 'Open', '2026-12-08 18:26:11'),
(2, 12, 'Retail Shelf Stock-Out Vision System', 'Detect empty shelf gaps from store camera snapshots.', 2400.00, '2027-01-15', 'In Progress', '2026-12-08 18:26:11'),
(3, 13, 'Clinical Note Entity Extraction Pipeline', 'Extract medications, symptoms, and lab terms from unstructured notes.', 2100.00, '2027-01-10', 'In Progress', '2026-12-08 18:26:11'),
(4, 14, 'Course Syllabus RAG Study Assistant', 'Answer student questions grounded strictly in lecture PDFs.', 1200.00, '2026-12-20', 'Open', '2026-12-08 18:26:11'),
(5, 15, 'Ad Copy Sentiment & Engagement Analyzer', 'Analyze campaign comments and predict engagement tone.', 750.00, '2026-12-18', 'Completed', '2026-12-08 18:26:11'),
(6, 16, 'Solar & Grid Load Forecasting Model', 'Forecast daily power demand across regional substations.', 2200.00, '2027-01-25', 'In Progress', '2026-12-08 18:26:11'),
(7, 17, 'Shipment Delay Risk & Route Analytics', 'Identify late-delivery corridors and operational bottlenecks.', 1600.00, '2026-12-30', 'Open', '2026-12-08 18:26:11'),
(8, 18, 'Receipt & Expense OCR Data Extractor', 'Parse uploaded expense bills into structured line items.', 950.00, '2026-12-22', 'Completed', '2026-12-08 18:26:11'),
(9, 19, 'Crop Yield & Weather Trend Analysis', 'Analyze seasonal yield records and rainfall indicators.', 1100.00, '2027-01-05', 'Open', '2026-12-08 18:26:11'),
(10, 20, 'News Article Topic & Summary Generator', 'Generate concise briefs and topic tags for editorial drafts.', 1400.00, '2026-12-27', 'In Progress', '2026-12-08 18:26:11'),
(11, 12, 'Customer Cohort & Repeat Purchase Report', 'Build repeat-purchase and churn cohorts for loyalty members.', 900.00, '2026-12-19', 'Completed', '2026-12-08 18:26:11');

-- --------------------------------------------------------

--
-- Table structure for table `project_assignments`
--

CREATE TABLE `project_assignments` (
  `assignment_id` int(11) NOT NULL,
  `project_id` int(11) NOT NULL,
  `freelancer_id` int(11) NOT NULL,
  `proposal_id` int(11) NOT NULL,
  `agreed_amount` decimal(10,2) NOT NULL,
  `assigned_date` date NOT NULL,
  `completion_date` date DEFAULT NULL,
  `assignment_status` enum('Active','Completed','Disputed') NOT NULL DEFAULT 'Active'
) ;

--
-- Dumping data for table `project_assignments`
--

INSERT INTO `project_assignments` (`assignment_id`, `project_id`, `freelancer_id`, `proposal_id`, `agreed_amount`, `assigned_date`, `completion_date`, `assignment_status`) VALUES
(1, 2, 3, 3, 2350.00, '2026-11-02', NULL, 'Active'),
(2, 3, 2, 4, 2050.00, '2026-11-03', NULL, 'Active'),
(3, 5, 2, 6, 700.00, '2026-10-15', '2026-10-23', 'Completed'),
(4, 6, 6, 7, 2150.00, '2026-11-05', NULL, 'Active'),
(5, 8, 8, 9, 900.00, '2026-10-18', '2026-10-27', 'Completed'),
(6, 10, 4, 11, 1350.00, '2026-11-06', NULL, 'Active'),
(7, 11, 9, 12, 850.00, '2026-10-20', '2026-10-28', 'Completed'),
(8, 1, 1, 1, 1750.00, '2026-11-08', NULL, 'Disputed'),
(9, 4, 4, 5, 1150.00, '2026-11-09', NULL, 'Active'),
(10, 7, 5, 8, 1500.00, '2026-11-10', NULL, 'Active');

--
-- Triggers `project_assignments`
--
DELIMITER $$
CREATE TRIGGER `trg_AfterInsert_Assignment` AFTER INSERT ON `project_assignments` FOR EACH ROW BEGIN
    UPDATE projects
    SET project_status = 'In Progress'
    WHERE project_id = NEW.project_id;

    UPDATE proposals
    SET proposal_status = 'Accepted'
    WHERE proposal_id = NEW.proposal_id;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `project_requirements`
--

CREATE TABLE `project_requirements` (
  `project_id` int(11) NOT NULL,
  `skill_id` int(11) NOT NULL,
  `required_level` enum('Beginner','Intermediate','Expert') NOT NULL DEFAULT 'Intermediate',
  `is_mandatory` tinyint(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `project_requirements`
--

INSERT INTO `project_requirements` (`project_id`, `skill_id`, `required_level`, `is_mandatory`) VALUES
(1, 1, 'Intermediate', 1),
(1, 11, 'Expert', 1),
(2, 4, 'Expert', 1),
(3, 5, 'Expert', 1),
(3, 12, 'Intermediate', 0),
(4, 3, 'Intermediate', 1),
(4, 8, 'Intermediate', 1),
(5, 10, 'Intermediate', 1),
(6, 2, 'Intermediate', 1),
(6, 7, 'Expert', 1),
(7, 6, 'Intermediate', 1),
(8, 9, 'Intermediate', 1),
(10, 3, 'Intermediate', 1);

-- --------------------------------------------------------

--
-- Table structure for table `proposals`
--

CREATE TABLE `proposals` (
  `proposal_id` int(11) NOT NULL,
  `project_id` int(11) NOT NULL,
  `freelancer_id` int(11) NOT NULL,
  `bid_amount` decimal(10,2) NOT NULL,
  `estimated_days` int(11) NOT NULL,
  `cover_letter` text NOT NULL,
  `proposal_status` enum('Pending','Accepted','Rejected','Withdrawn') NOT NULL DEFAULT 'Pending',
  `submitted_at` timestamp NOT NULL DEFAULT current_timestamp()
) ;

--
-- Dumping data for table `proposals`
--

INSERT INTO `proposals` (`proposal_id`, `project_id`, `freelancer_id`, `bid_amount`, `estimated_days`, `cover_letter`, `proposal_status`, `submitted_at`) VALUES
(1, 1, 1, 1750.00, 14, 'Experienced with imbalanced fraud datasets and precision-recall tuning.', 'Pending', '2026-12-08 18:26:11'),
(2, 1, 7, 1800.00, 12, 'Can deliver a scored model plus a clean inference script.', 'Pending', '2026-12-08 18:26:11'),
(3, 2, 3, 2350.00, 18, 'Built similar retail shelf detection pipelines with YOLOv8.', 'Accepted', '2026-12-08 18:26:11'),
(4, 3, 2, 2050.00, 16, 'Strong background in domain NER and clinical text normalization.', 'Accepted', '2026-12-08 18:26:11'),
(5, 4, 4, 1150.00, 10, 'Will implement chunking, embeddings, and source citations.', 'Pending', '2026-12-08 18:26:11'),
(6, 5, 2, 700.00, 7, 'Ready to deliver sentiment polarity and topic breakdown fast.', 'Accepted', '2026-12-08 18:26:11'),
(7, 6, 6, 2150.00, 15, 'Specialize in multivariate time-series neural forecasting.', 'Accepted', '2026-12-08 18:26:11'),
(8, 7, 5, 1500.00, 11, 'Will build clear delay root-cause breakdowns and dashboards.', 'Pending', '2026-12-08 18:26:11'),
(9, 8, 8, 900.00, 8, 'Experienced with noisy receipt layouts and field validation.', 'Accepted', '2026-12-08 18:26:11'),
(10, 9, 5, 1050.00, 9, 'Can produce clear seasonal trend comparisons and summaries.', 'Pending', '2026-12-08 18:26:11'),
(11, 10, 4, 1350.00, 11, 'Will build structured summarization with factual checks.', 'Accepted', '2026-12-08 18:26:11'),
(12, 11, 9, 850.00, 7, 'Experienced in cohort retention tables and customer segments.', 'Accepted', '2026-12-08 18:26:11'),
(13, 9, 1, 100.00, 3, 'yo', 'Pending', '2026-12-08 18:40:09');

-- --------------------------------------------------------

--
-- Table structure for table `reviews`
--

CREATE TABLE `reviews` (
  `review_id` int(11) NOT NULL,
  `assignment_id` int(11) NOT NULL,
  `reviewer_id` int(11) NOT NULL,
  `reviewee_id` int(11) NOT NULL,
  `rating` int(11) NOT NULL,
  `comment` text DEFAULT NULL,
  `reviewed_at` timestamp NOT NULL DEFAULT current_timestamp()
) ;

--
-- Dumping data for table `reviews`
--

INSERT INTO `reviews` (`review_id`, `assignment_id`, `reviewer_id`, `reviewee_id`, `rating`, `comment`, `reviewed_at`) VALUES
(1, 3, 15, 2, 5, 'Clear sentiment analysis and delivered ahead of schedule.', '2026-12-08 18:26:11'),
(2, 3, 2, 15, 5, 'Well-defined requirements and prompt feedback.', '2026-12-08 18:26:11'),
(3, 5, 18, 8, 4, 'Accurate extraction on most receipts; minor formatting edge cases.', '2026-12-08 18:26:11'),
(4, 5, 8, 18, 5, 'Smooth communication and clear sample files.', '2026-12-08 18:26:11'),
(5, 7, 12, 9, 5, 'Helpful cohort breakdown that guided our retention plan.', '2026-12-08 18:26:11'),
(6, 7, 9, 12, 4, 'Good data access and clear business questions.', '2026-12-08 18:26:11'),
(7, 1, 12, 3, 4, 'Strong computer vision progress on test images.', '2026-12-08 18:26:11'),
(8, 2, 13, 2, 5, 'Thorough domain understanding for clinical text.', '2026-12-08 18:26:11'),
(9, 6, 20, 4, 5, 'Clean summarization workflow and helpful documentation.', '2026-12-08 18:26:11'),
(10, 8, 11, 1, 2, 'Scope and dataset readiness caused a delay during review.', '2026-12-08 18:26:11');

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `user_id` int(11) NOT NULL,
  `full_name` varchar(100) NOT NULL,
  `email` varchar(120) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `phone` varchar(25) DEFAULT NULL,
  `role` enum('Freelancer','Client','Admin','Manager') NOT NULL,
  `account_status` enum('Active','Suspended','Inactive') NOT NULL DEFAULT 'Active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`user_id`, `full_name`, `email`, `password_hash`, `phone`, `role`, `account_status`, `created_at`) VALUES
(1, 'Nimal Perera', 'nimal.perera@aihub.lk', '123', '+94771000001', 'Freelancer', 'Active', '2026-12-08 18:26:11'),
(2, 'Kavindi Silva', 'kavindi.silva@aihub.lk', '$2y$10$demo_hash_02', '+94771000002', 'Freelancer', 'Active', '2026-12-08 18:26:11'),
(3, 'Roshan Fernando', 'roshan.fernando@aihub.lk', '$2y$10$demo_hash_03', '+94771000003', 'Freelancer', 'Active', '2026-12-08 18:26:11'),
(4, 'Tharushi Jayawardena', 'tharushi.j@aihub.lk', '$2y$10$demo_hash_04', '+94771000004', 'Freelancer', 'Active', '2026-12-08 18:26:11'),
(5, 'Dinesh Wickramasinghe', 'dinesh.w@aihub.lk', '$2y$10$demo_hash_05', '+94771000005', 'Freelancer', 'Active', '2026-12-08 18:26:11'),
(6, 'Anushka Senanayake', 'anushka.s@aihub.lk', '$2y$10$demo_hash_06', '+94771000006', 'Freelancer', 'Active', '2026-12-08 18:26:11'),
(7, 'Sachithra Bandara', 'sachithra.b@aihub.lk', '$2y$10$demo_hash_07', '+94771000007', 'Freelancer', 'Active', '2026-12-08 18:26:11'),
(8, 'Dilshan Gunasekara', 'dilshan.g@aihub.lk', '$2y$10$demo_hash_08', '+94771000008', 'Freelancer', 'Active', '2026-12-08 18:26:11'),
(9, 'Malithi Rajapaksha', 'malithi.r@aihub.lk', '$2y$10$demo_hash_09', '+94771000009', 'Freelancer', 'Active', '2026-12-08 18:26:11'),
(10, 'Chamara Dissanayake', 'chamara.d@aihub.lk', '$2y$10$demo_hash_10', '+94771000010', 'Freelancer', 'Active', '2026-12-08 18:26:11'),
(11, 'Lanka FinTech Labs', 'hello@lankafintech.lk', '$2y$10$demo_hash_11', '+94112000011', 'Client', 'Active', '2026-12-08 18:26:11'),
(12, 'Ceylon Retail Group', 'procurement@ceylonretail.lk', '$2y$10$demo_hash_12', '+94112000012', 'Client', 'Active', '2026-12-08 18:26:11'),
(13, 'Helix Health Systems', 'ai@helixhealth.org', '$2y$10$demo_hash_13', '+94112000013', 'Client', 'Active', '2026-12-08 18:26:11'),
(14, 'Nuwan De Silva', 'nuwan.desilva@mail.lk', '$2y$10$demo_hash_14', '+94711000014', 'Client', 'Active', '2026-12-08 18:26:11'),
(15, 'Ayesha Farook', 'ayesha.farook@mail.lk', '$2y$10$demo_hash_15', '+94711000015', 'Client', 'Active', '2026-12-08 18:26:11'),
(16, 'GreenGrid Energy', 'ops@greengrid.lk', '$2y$10$demo_hash_16', '+94112000016', 'Client', 'Active', '2026-12-08 18:26:11'),
(17, 'Horizon Logistics', 'tech@horizonlogistics.lk', '$2y$10$demo_hash_17', '+94112000017', 'Client', 'Active', '2026-12-08 18:26:11'),
(18, 'Kushan Rathnayake', 'kushan.r@mail.lk', '$2y$10$demo_hash_18', '+94761000018', 'Client', 'Active', '2026-12-08 18:26:11'),
(19, 'Southern Agro Tech', 'data@southernagro.lk', '$2y$10$demo_hash_19', '+94912000019', 'Client', 'Active', '2026-12-08 18:26:11'),
(20, 'Metro Media Digital', 'innovation@metromedia.lk', '$2y$10$demo_hash_20', '+94112000020', 'Client', 'Active', '2026-12-08 18:26:11'),
(21, 'Admin Samadhi', 'admin.samadhi@aihub.lk', '$2y$10$demo_hash_21', '+94771000021', 'Admin', 'Active', '2026-12-08 18:26:11'),
(22, 'Admin Ravindu', 'admin.ravindu@aihub.lk', '123', '+94771000022', 'Admin', 'Active', '2026-12-08 18:26:11'),
(23, 'Manager Nadeesha', 'manager.nadeesha@aihub.lk', '$2y$10$demo_hash_23', '+94771000023', 'Manager', 'Active', '2026-12-08 18:26:11');

-- --------------------------------------------------------

--
-- Stand-in structure for view `vw_highbudgetprojects`
-- (See below for the actual view)
--
CREATE TABLE `vw_highbudgetprojects` (
`project_id` int(11)
,`title` varchar(150)
,`budget` decimal(10,2)
,`deadline` date
,`project_status` enum('Open','In Progress','Completed','Cancelled')
);

-- --------------------------------------------------------

--
-- Stand-in structure for view `vw_projectdetails`
-- (See below for the actual view)
--
CREATE TABLE `vw_projectdetails` (
`project_id` int(11)
,`title` varchar(150)
,`client_name` varchar(150)
,`budget` decimal(10,2)
,`deadline` date
,`project_status` enum('Open','In Progress','Completed','Cancelled')
);

-- --------------------------------------------------------

--
-- Structure for view `vw_highbudgetprojects`
--
DROP TABLE IF EXISTS `vw_highbudgetprojects`;

CREATE ALGORITHM=UNDEFINED DEFINER=`root`@`localhost` SQL SECURITY DEFINER VIEW `vw_highbudgetprojects`  AS SELECT `projects`.`project_id` AS `project_id`, `projects`.`title` AS `title`, `projects`.`budget` AS `budget`, `projects`.`deadline` AS `deadline`, `projects`.`project_status` AS `project_status` FROM `projects` WHERE `projects`.`budget` >= 1500.00 ;

-- --------------------------------------------------------

--
-- Structure for view `vw_projectdetails`
--
DROP TABLE IF EXISTS `vw_projectdetails`;

CREATE ALGORITHM=UNDEFINED DEFINER=`root`@`localhost` SQL SECURITY DEFINER VIEW `vw_projectdetails`  AS SELECT `p`.`project_id` AS `project_id`, `p`.`title` AS `title`, coalesce(`c`.`organization_name`,`u`.`full_name`) AS `client_name`, `p`.`budget` AS `budget`, `p`.`deadline` AS `deadline`, `p`.`project_status` AS `project_status` FROM ((`projects` `p` join `clients` `c` on(`p`.`client_id` = `c`.`client_id`)) join `users` `u` on(`c`.`client_id` = `u`.`user_id`)) ;

--
-- Indexes for dumped tables
--

--
-- Indexes for table `ai_services`
--
ALTER TABLE `ai_services`
  ADD PRIMARY KEY (`service_id`),
  ADD KEY `fk_services_freelancer` (`freelancer_id`);

--
-- Indexes for table `ai_skills`
--
ALTER TABLE `ai_skills`
  ADD PRIMARY KEY (`skill_id`),
  ADD UNIQUE KEY `skill_name` (`skill_name`);

--
-- Indexes for table `clients`
--
ALTER TABLE `clients`
  ADD PRIMARY KEY (`client_id`);

--
-- Indexes for table `disputes`
--
ALTER TABLE `disputes`
  ADD PRIMARY KEY (`dispute_id`),
  ADD KEY `fk_disputes_assignment` (`assignment_id`),
  ADD KEY `fk_disputes_raiser` (`raised_by`),
  ADD KEY `fk_disputes_resolver` (`resolved_by`);

--
-- Indexes for table `freelancers`
--
ALTER TABLE `freelancers`
  ADD PRIMARY KEY (`freelancer_id`);

--
-- Indexes for table `freelancer_skills`
--
ALTER TABLE `freelancer_skills`
  ADD PRIMARY KEY (`freelancer_id`,`skill_id`),
  ADD KEY `fk_fs_skill` (`skill_id`);

--
-- Indexes for table `payments`
--
ALTER TABLE `payments`
  ADD PRIMARY KEY (`payment_id`),
  ADD KEY `fk_payments_assignment` (`assignment_id`);

--
-- Indexes for table `projects`
--
ALTER TABLE `projects`
  ADD PRIMARY KEY (`project_id`),
  ADD KEY `fk_projects_client` (`client_id`);

--
-- Indexes for table `project_assignments`
--
ALTER TABLE `project_assignments`
  ADD PRIMARY KEY (`assignment_id`),
  ADD UNIQUE KEY `project_id` (`project_id`),
  ADD UNIQUE KEY `proposal_id` (`proposal_id`),
  ADD KEY `fk_assign_freelancer` (`freelancer_id`);

--
-- Indexes for table `project_requirements`
--
ALTER TABLE `project_requirements`
  ADD PRIMARY KEY (`project_id`,`skill_id`),
  ADD KEY `fk_pr_skill` (`skill_id`);

--
-- Indexes for table `proposals`
--
ALTER TABLE `proposals`
  ADD PRIMARY KEY (`proposal_id`),
  ADD UNIQUE KEY `uq_project_freelancer_proposal` (`project_id`,`freelancer_id`),
  ADD KEY `fk_proposals_freelancer` (`freelancer_id`);

--
-- Indexes for table `reviews`
--
ALTER TABLE `reviews`
  ADD PRIMARY KEY (`review_id`),
  ADD UNIQUE KEY `uq_assignment_reviewer` (`assignment_id`,`reviewer_id`),
  ADD KEY `fk_reviews_reviewer` (`reviewer_id`),
  ADD KEY `fk_reviews_reviewee` (`reviewee_id`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`user_id`),
  ADD UNIQUE KEY `email` (`email`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `ai_services`
--
ALTER TABLE `ai_services`
  MODIFY `service_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `ai_skills`
--
ALTER TABLE `ai_skills`
  MODIFY `skill_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=13;

--
-- AUTO_INCREMENT for table `disputes`
--
ALTER TABLE `disputes`
  MODIFY `dispute_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT for table `payments`
--
ALTER TABLE `payments`
  MODIFY `payment_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `projects`
--
ALTER TABLE `projects`
  MODIFY `project_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `project_assignments`
--
ALTER TABLE `project_assignments`
  MODIFY `assignment_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `proposals`
--
ALTER TABLE `proposals`
  MODIFY `proposal_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `reviews`
--
ALTER TABLE `reviews`
  MODIFY `review_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `user_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=24;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `ai_services`
--
ALTER TABLE `ai_services`
  ADD CONSTRAINT `fk_services_freelancer` FOREIGN KEY (`freelancer_id`) REFERENCES `freelancers` (`freelancer_id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `clients`
--
ALTER TABLE `clients`
  ADD CONSTRAINT `fk_clients_user` FOREIGN KEY (`client_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `disputes`
--
ALTER TABLE `disputes`
  ADD CONSTRAINT `fk_disputes_assignment` FOREIGN KEY (`assignment_id`) REFERENCES `project_assignments` (`assignment_id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_disputes_raiser` FOREIGN KEY (`raised_by`) REFERENCES `users` (`user_id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_disputes_resolver` FOREIGN KEY (`resolved_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Constraints for table `freelancers`
--
ALTER TABLE `freelancers`
  ADD CONSTRAINT `fk_freelancers_user` FOREIGN KEY (`freelancer_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `freelancer_skills`
--
ALTER TABLE `freelancer_skills`
  ADD CONSTRAINT `fk_fs_freelancer` FOREIGN KEY (`freelancer_id`) REFERENCES `freelancers` (`freelancer_id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_fs_skill` FOREIGN KEY (`skill_id`) REFERENCES `ai_skills` (`skill_id`) ON UPDATE CASCADE;

--
-- Constraints for table `payments`
--
ALTER TABLE `payments`
  ADD CONSTRAINT `fk_payments_assignment` FOREIGN KEY (`assignment_id`) REFERENCES `project_assignments` (`assignment_id`) ON UPDATE CASCADE;

--
-- Constraints for table `projects`
--
ALTER TABLE `projects`
  ADD CONSTRAINT `fk_projects_client` FOREIGN KEY (`client_id`) REFERENCES `clients` (`client_id`) ON UPDATE CASCADE;

--
-- Constraints for table `project_assignments`
--
ALTER TABLE `project_assignments`
  ADD CONSTRAINT `fk_assign_freelancer` FOREIGN KEY (`freelancer_id`) REFERENCES `freelancers` (`freelancer_id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_assign_project` FOREIGN KEY (`project_id`) REFERENCES `projects` (`project_id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_assign_proposal` FOREIGN KEY (`proposal_id`) REFERENCES `proposals` (`proposal_id`) ON UPDATE CASCADE;

--
-- Constraints for table `project_requirements`
--
ALTER TABLE `project_requirements`
  ADD CONSTRAINT `fk_pr_project` FOREIGN KEY (`project_id`) REFERENCES `projects` (`project_id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_pr_skill` FOREIGN KEY (`skill_id`) REFERENCES `ai_skills` (`skill_id`) ON UPDATE CASCADE;

--
-- Constraints for table `proposals`
--
ALTER TABLE `proposals`
  ADD CONSTRAINT `fk_proposals_freelancer` FOREIGN KEY (`freelancer_id`) REFERENCES `freelancers` (`freelancer_id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_proposals_project` FOREIGN KEY (`project_id`) REFERENCES `projects` (`project_id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `reviews`
--
ALTER TABLE `reviews`
  ADD CONSTRAINT `fk_reviews_assignment` FOREIGN KEY (`assignment_id`) REFERENCES `project_assignments` (`assignment_id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_reviews_reviewee` FOREIGN KEY (`reviewee_id`) REFERENCES `users` (`user_id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_reviews_reviewer` FOREIGN KEY (`reviewer_id`) REFERENCES `users` (`user_id`) ON UPDATE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
