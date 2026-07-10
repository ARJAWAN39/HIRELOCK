-- cameronventure-- phpMyAdmin SQL Dump
-- version 5.2.3
-- https://www.phpmyadmin.net/
--
-- Host: localhost:3306
-- Generation Time: Jan 12, 2026 at 04:34 PM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.4.14

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";
SET FOREIGN_KEY_CHECKS = 0;


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `hirelock_db`
--

-- --------------------------------------------------------

--
-- Table structure for table `access_requests`
--

CREATE TABLE `access_requests` (
  `id` int(11) NOT NULL,
  `company_name` varchar(200) NOT NULL,
  `company_email` varchar(200) NOT NULL,
  `company_phone` varchar(50) NOT NULL,
  `ssm_number` varchar(50) NOT NULL,
  `ssm_document` varchar(255) DEFAULT NULL,
  `first_name` varchar(100) NOT NULL,
  `last_name` varchar(100) NOT NULL,
  `contact_phone` varchar(50) NOT NULL,
  `job_title` varchar(150) NOT NULL,
  `company_size` varchar(50) NOT NULL,
  `notes` text DEFAULT NULL,
  `status` enum('pending','approved','rejected') DEFAULT 'pending',
  `updated_by` int(11) DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `access_requests`
--

INSERT INTO `access_requests` (`id`, `company_name`, `company_email`, `company_phone`, `ssm_number`, `ssm_document`, `first_name`, `last_name`, `contact_phone`, `job_title`, `company_size`, `notes`, `status`, `updated_by`, `updated_at`, `created_at`) VALUES
(19, 'TechNova Solutions Sdn. Bhd.', 'dagiyix649@gopicta.com', '+60172360480', '202101034512', 'ssm_1767948066_1213.pdf', 'RAVEEN', 'KRISHNAN', '+60172360480', 'HR Manager', '11-50', '', 'approved', 1, '2026-01-09 16:42:38', '2025-10-09 08:41:06'),
(20, 'UTHM', 'ci230131@student.uthm.edu.my', '+60172360480', 'test123', 'ssm_1767948450_2680.pdf', 'AR', 'JAWAN', '+60172360480', 'Recruiter', '11-50', '', 'approved', 1, '2026-01-09 16:47:44', '2025-10-09 08:47:30'),
(21, 'BlueOrbit Digital Ventures Sdn. Bhd.', 'iqapi@airsworld.net', '+60184567823', '201905067891', 'ssm_1767948745_8940.pdf', 'AISYAH', 'HAKIM', '+60198765432', 'HR Manager', '51-200', '', 'approved', 1, '2026-01-09 16:53:34', '2025-11-09 08:52:25'),
(22, 'Nexora Innovations Sdn. Bhd.', '6i2v7@airsworld.net', '+60111223344', '202204089321', NULL, 'DANIEL', 'LIM', '+60166778899', 'Director / Founder', '1-10', '', 'approved', 1, '2026-01-09 16:57:48', '2025-12-09 08:57:11'),
(23, 'Zenbyte Technologies Sdn. Bhd.', '7gu5u@airsworld.net', '+60135556677', '202003045678', NULL, 'PRIYA', 'NAIR', '+60189997766', 'HR Executive', '201-500', 'Our company is quite big, so we are interested in this kind system to ease our HR workflow.', 'pending', NULL, NULL, '2026-01-09 09:01:27'),
(24, 'Apex Infoworks Sdn. Bhd.', '7gu5u@airsworld.net', '+60172224455', '201807023456', 'ssm_1767949642_3287.pdf', 'FARIS', 'AZMAN', '+60194443322', 'HR Executive', '11-50', '', 'approved', 1, '2026-01-10 20:03:31', '2026-01-09 09:07:22');

-- --------------------------------------------------------

--
-- Table structure for table `activity_logs`
--

CREATE TABLE `activity_logs` (
  `id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `action` varchar(50) DEFAULT NULL,
  `details` text DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `activity_logs`
--

INSERT INTO `activity_logs` (`id`, `user_id`, `action`, `details`, `ip_address`, `created_at`) VALUES
(7, 20, 'company_update', 'Updated company profile', '::1', '2026-01-10 14:32:31'),
(8, 20, 'company_profile_update', 'Updated company profile section: overview', '::1', '2026-01-10 15:26:48'),
(9, 20, 'company_profile_update', 'Updated company profile section: overview', '::1', '2026-01-10 15:27:00'),
(10, 20, 'company_profile_update', 'Updated company profile section: overview', '::1', '2026-01-11 13:05:52'),
(11, 20, 'company_profile_update', 'Updated company profile section: overview', '::1', '2026-01-11 13:15:53'),
(12, 20, 'company_profile_update', 'Updated company profile section: overview', '::1', '2026-01-11 13:16:02'),
(13, 20, 'company_profile_update', 'Updated company profile section: address', '::1', '2026-01-11 13:16:19');

-- --------------------------------------------------------

--
-- Table structure for table `applications`
--

CREATE TABLE `applications` (
  `id` int(11) NOT NULL,
  `job_id` int(11) DEFAULT NULL,
  `candidate_name` varchar(255) DEFAULT NULL,
  `candidate_email` varchar(255) DEFAULT NULL,
  `resume_path` varchar(500) DEFAULT NULL,
  `status` enum('pending','reviewed','shortlisted','rejected','hired') DEFAULT 'pending',
  `match_score` decimal(5,2) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `companies`
--

CREATE TABLE `companies` (
  `id` int(11) NOT NULL,
  `request_id` int(11) DEFAULT NULL,
  `company_name` varchar(255) NOT NULL,
  `ssm_number` varchar(50) NOT NULL,
  `company_email` varchar(255) NOT NULL,
  `phone` varchar(50) DEFAULT NULL,
  `website` varchar(255) DEFAULT NULL,
  `address_line1` varchar(255) DEFAULT NULL,
  `address_line2` varchar(255) DEFAULT NULL,
  `city` varchar(100) DEFAULT NULL,
  `state` varchar(100) DEFAULT NULL,
  `postcode` varchar(20) DEFAULT NULL,
  `country` varchar(100) DEFAULT 'Malaysia',
  `industry` varchar(150) DEFAULT NULL,
  `company_size` enum('1-10','11-50','51-200','201-500','500+') DEFAULT '1-10',
  `description` text DEFAULT NULL,
  `logo` varchar(255) DEFAULT NULL,
  `status` enum('pending','approved','rejected') DEFAULT 'pending',
  `email_verified_at` timestamp NULL DEFAULT NULL,
  `email_verification_token_hash` char(64) DEFAULT NULL,
  `email_verification_expires_at` datetime DEFAULT NULL,
  `verified_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `companies`
--

INSERT INTO `companies` (`id`, `request_id`, `company_name`, `ssm_number`, `company_email`, `phone`, `website`, `address_line1`, `address_line2`, `city`, `state`, `postcode`, `country`, `industry`, `company_size`, `description`, `logo`, `status`, `verified_at`, `created_at`, `updated_at`) VALUES
(10, NULL, 'TechNova Solutions Sdn. Bhd.', '202101034512', 'dagiyix649@gopicta.com', NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Malaysia', NULL, '1-10', NULL, NULL, 'approved', NULL, '2026-01-09 08:42:38', '2026-01-09 08:42:38'),
(11, NULL, 'UTHM', 'test123', 'ci230131@student.uthm.edu.my', '', '', 'TEST ADDRESS', 'UTHM', NULL, NULL, NULL, 'Malaysia', 'Technology', '11-50', '', NULL, 'approved', NULL, '2026-01-09 08:47:44', '2026-01-11 13:16:19'),
(12, NULL, 'BlueOrbit Digital Ventures Sdn. Bhd.', '201905067891', 'iqapi@airsworld.net', NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Malaysia', NULL, '1-10', NULL, NULL, 'approved', NULL, '2026-01-09 08:53:34', '2026-01-09 08:53:34'),
(13, NULL, 'Nexora Innovations Sdn. Bhd.', '202204089321', '6i2v7@airsworld.net', NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Malaysia', NULL, '1-10', NULL, NULL, 'approved', NULL, '2026-01-09 08:57:48', '2026-01-09 08:57:48'),
(14, NULL, 'Apex Infoworks Sdn. Bhd.', '201807023456', '7gu5u@airsworld.net', NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Malaysia', NULL, '1-10', NULL, NULL, 'approved', NULL, '2026-01-10 12:03:31', '2026-01-10 12:03:31');

-- --------------------------------------------------------

--
-- Table structure for table `email_logs`
--

CREATE TABLE `email_logs` (
  `id` int(11) NOT NULL,
  `to_email` varchar(255) NOT NULL,
  `subject` varchar(255) NOT NULL,
  `status` enum('sent','failed','pending') NOT NULL DEFAULT 'pending',
  `sent_at` datetime DEFAULT NULL,
  `related_id` int(11) DEFAULT NULL,
  `related_type` varchar(50) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `email_logs`
--

INSERT INTO `email_logs` (`id`, `to_email`, `subject`, `status`, `sent_at`, `related_id`, `related_type`, `created_at`) VALUES
(7, 'ci230131@student.uthm.edu.my', '🎉 Your HIRELOCK Access Has Been Approved!', 'sent', '2026-01-06 21:58:56', 18, 'access_request', '2026-01-06 13:58:56'),
(8, 'dagiyix649@gopicta.com', '🎉 Your HIRELOCK Access Has Been Approved!', 'sent', '2026-01-09 16:42:42', 19, 'access_request', '2026-01-09 08:42:42'),
(9, 'ci230131@student.uthm.edu.my', '🎉 Your HIRELOCK Access Has Been Approved!', 'sent', '2026-01-09 16:47:48', 20, 'access_request', '2026-01-09 08:47:48'),
(10, 'iqapi@airsworld.net', '🎉 Your HIRELOCK Access Has Been Approved!', 'sent', '2026-01-09 16:53:37', 21, 'access_request', '2026-01-09 08:53:37'),
(11, '6i2v7@airsworld.net', '🎉 Your HIRELOCK Access Has Been Approved!', 'sent', '2026-01-09 16:57:52', 22, 'access_request', '2026-01-09 08:57:52'),
(12, '7gu5u@airsworld.net', '🎉 Your HIRELOCK Access Has Been Approved!', 'sent', '2026-01-10 20:03:35', 24, 'access_request', '2026-01-10 12:03:35');

-- --------------------------------------------------------

--
-- Table structure for table `job_board_credentials`
--

CREATE TABLE `job_board_credentials` (
  `id` int(11) NOT NULL,
  `company_id` int(11) NOT NULL,
  `platform` enum('jobisite','postjobfree') NOT NULL,
  `username` varchar(255) NOT NULL,
  `password_encrypted` text NOT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `job_board_credentials`
--

INSERT INTO `job_board_credentials` (`id`, `company_id`, `platform`, `username`, `password_encrypted`, `is_active`, `created_at`, `updated_at`) VALUES
(1, 11, 'jobisite', 'AR30', '+u/ZbAWcO1ZrEJMmdS+3KbVfFbzKPZR+wmS/TQa+9e8=', 1, '2026-01-12 10:00:05', '2026-01-12 10:28:58'),
(5, 11, 'postjobfree', 'proravin30@gmail.com', '+u/ZbAWcO1ZrEJMmdS+3KbVfFbzKPZR+wmS/TQa+9e8=', 1, '2026-01-12 11:12:59', '2026-01-12 11:12:59');

-- --------------------------------------------------------

--
-- Table structure for table `job_postings`
--

CREATE TABLE `job_postings` (
  `id` int(11) NOT NULL,
  `company_id` int(11) DEFAULT NULL,
  `job_title` varchar(255) DEFAULT NULL,
  `job_description` text DEFAULT NULL,
  `skills` varchar(255) DEFAULT NULL,
  `job_requirements` text DEFAULT NULL,
  `job_type` varchar(50) DEFAULT NULL,
  `state` varchar(100) DEFAULT NULL,
  `city` varchar(100) DEFAULT NULL,
  `company_email` varchar(255) DEFAULT NULL,
  `location` varchar(100) DEFAULT NULL,
  `salary_range` varchar(100) DEFAULT NULL,
  `apply_url` varchar(255) DEFAULT NULL,
  `status` enum('draft','active','closed') DEFAULT 'draft',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `closing_date` date DEFAULT NULL,
  `is_auto_close` tinyint(1) DEFAULT 1,
  `salary_min` decimal(10,2) DEFAULT NULL,
  `salary_max` decimal(10,2) DEFAULT NULL,
  `experience_years` int(11) DEFAULT 0,
  `education_level` varchar(100) DEFAULT NULL,
  `application_deadline` date DEFAULT NULL,
  `job_category` varchar(100) DEFAULT 'IT',
  `contact_person` varchar(255) DEFAULT NULL,
  `contact_phone` varchar(20) DEFAULT NULL,
  `remote_percentage` int(11) DEFAULT 0,
  `benefits` text DEFAULT NULL,
  `application_url` varchar(500) DEFAULT NULL,
  `views_count` int(11) DEFAULT 0,
  `applications_count` int(11) DEFAULT 0,
  `last_updated` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `validation_errors` text DEFAULT NULL,
  `draft_data` longtext DEFAULT NULL COMMENT 'Stores draft form data as JSON',
  `step_completed` int(11) DEFAULT 1 COMMENT 'Last completed step'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `job_postings`
--

INSERT INTO `job_postings` (`id`, `company_id`, `job_title`, `job_description`, `skills`, `job_requirements`, `job_type`, `state`, `city`, `company_email`, `location`, `salary_range`, `apply_url`, `status`, `created_at`, `closing_date`, `is_auto_close`, `salary_min`, `salary_max`, `experience_years`, `education_level`, `application_deadline`, `job_category`, `contact_person`, `contact_phone`, `remote_percentage`, `benefits`, `application_url`, `views_count`, `applications_count`, `last_updated`, `validation_errors`, `draft_data`, `step_completed`) VALUES
('1', '1', 'Frontend Developer', '<p>We are looking for a Frontend Developer to build responsive recruiter dashboards and candidate tracking interfaces.</p>', 'JavaScript,React,Tailwind CSS,REST API,MySQL', '<ul><li>Bachelor degree in Computer Science or related field</li><li>2+ years of frontend experience</li><li>Strong React and API integration skills</li></ul>', 'full-time', 'Kuala Lumpur', 'Kuala Lumpur', 'hr@nexhire.com', 'hybrid', 'RM 4500 - RM 6500 per month', 'http://hirelock.arjawan/job/apply.php?job_id=1', 'active', '2026-05-01 09:00:00', '2026-05-12', '1', '4500.00', '6500.00', '2', 'Bachelor Degree', '2026-05-10', 'IT & Software', 'Aisyah Rahman', '+6012-880 1100', '40', 'Medical coverage, EPF, annual bonus', 'http://hirelock.arjawan/job/apply.php?job_id=1', '28', '2', '2026-06-07 19:56:03', '0', '', '4'),
('2', '1', 'Data Analyst', '<p>Support recruiter decision-making with dashboards, data cleaning, and reporting automation.</p>', 'SQL,Python,Power BI,Excel,Communication', '<ul><li>Diploma or Bachelor degree in Data Science, Statistics, or related field</li><li>Experience with SQL and reporting tools</li></ul>', 'full-time', 'Selangor', 'Subang Jaya', 'hr@nexhire.com', 'office', 'RM 4000 - RM 6000 per month', 'http://hirelock.arjawan/job/apply.php?job_id=2', 'active', '2026-05-02 10:30:00', '2026-05-05', '1', '4000.00', '6000.00', '1', 'Bachelor Degree', '2026-05-12', 'Engineering', 'Faris Hakim', '+6012-880 1101', '0', 'Training allowance, flexible hours', 'http://hirelock.arjawan/job/apply.php?job_id=2', '16', '1', '2026-06-07 19:56:03', '0', '', '4'),
('3', '2', 'Research Assistant', '<p>Assist in literature review, data entry, project coordination, and reporting tasks for research teams.</p>', 'Microsoft Word,Excel,Administrative Support,Communication,Documentation', '<ul><li>Diploma or Bachelor degree</li><li>Detail oriented and comfortable with documents and spreadsheets</li></ul>', 'contract', 'Johor', 'Batu Pahat', 'careers@brightpathlabs.com', 'office', 'RM 2200 - RM 3200 per month', 'http://hirelock.arjawan/job/apply.php?job_id=3', 'active', '2026-05-03 14:00:00', '2026-05-17', '1', '2200.00', '3200.00', '1', 'Diploma', '2026-05-15', 'Administration', 'Daniel Tan', '+6017-300 4400', '0', 'Meal allowance, annual leave', 'http://hirelock.arjawan/job/apply.php?job_id=3', '11', '2', '2026-06-07 19:56:03', '0', '', '4'),
('4', '2', 'Junior Data Scientist', '<p>Work with research and recruitment datasets to build insights and early prediction models.</p>', 'Python,SQL,Tableau,Machine Learning,Communication', '<ul><li>Bachelor degree in Data Science, Computer Science, or Statistics</li><li>Knowledge of Python and SQL</li></ul>', 'full-time', 'Johor', 'Batu Pahat', 'careers@brightpathlabs.com', 'hybrid', 'RM 4200 - RM 7000 per month', 'http://hirelock.arjawan/job/apply.php?job_id=4', 'draft', '2026-05-05 11:00:00', '2026-05-18', '1', '4200.00', '7000.00', '1', 'Bachelor Degree', '2026-05-18', 'Engineering', 'Daniel Tan', '+6017-300 4400', '30', 'Project allowance, hybrid work', 'http://hirelock.arjawan/job/apply.php?job_id=4', '5', '2', '2026-06-07 19:56:03', '0', '', '3'),
('14', '3', 'Software QA Analyst', '<p>Own manual and automated testing for web-based HR products, validate APIs, and support sprint release quality.</p>', 'Manual Testing,Selenium,Postman,Jira,SQL,API Testing,Agile Scrum', '<ul><li>Bachelor degree or diploma in Computer Science, IT, or related field</li><li>2+ years of QA or software testing experience</li><li>Experience with Selenium, Postman, SQL, and defect reporting</li></ul>', 'full-time', 'Selangor', 'Petaling Jaya', 'sample.hr@technova.example', 'hybrid', 'RM 5,500 - RM 7,500 per month', 'http://hirelock.arjawan/job/apply.php', 'active', '2026-05-02 10:00:00', '2026-06-15', '1', '5500.00', '7500.00', '3', 'Bachelor Degree', '2026-06-15', 'IT & Software', 'Melissa Tan', '+6012-880 7741', '40', 'Medical coverage, hybrid work, annual bonus, certification allowance', 'http://hirelock.arjawan/job/apply.php', '34', '1', '2026-06-07 19:56:03', '0', '', '4'),
('20', '1', 'Junior Software Developer', '<p>We are looking for a Frontend Developer to build responsive recruiter dashboards and candidate tracking interfaces.</p>', 'REST API,Python,MySQL', '<ul><li>Bachelor degree in Computer Science or related field</li><li>2+ years of frontend experience</li><li>Strong React and API integration skills</li></ul>', 'full-time', 'Kedah', 'Kulim', 'hr@nexhire.com', 'office', 'RM 2,000 - RM 10,000 per month', 'http://hirelock.arjawan/job/apply.php?job_id=20', 'draft', '2026-05-20 17:56:08', '2026-06-19', '1', '2000.00', '10000.00', '1', 'Bachelor\'s Degree', '2026-06-19', 'IT & Software', 'Aisyah Rahman', '+603-2770 1200', '0', 'Medical, EPF, SOCSO, Paid Leaves', 'http://hirelock.arjawan/job/apply.php?job_id=20', '59', '0', '2026-06-07 19:56:03', '0', '', '1'),
('25', '1', 'Senior UX/UI Designer', '<h3>About the Role</h3><p>We are looking for a Senior UX/UI Designer to lead design initiatives for our web and mobile products. You will collaborate closely with product management and engineering to design beautiful, intuitive interfaces.</p><h3>Responsibilities</h3><ul><li>Create wireframes, user flows, and high-fidelity mockups.</li><li>Conduct user research and usability testing.</li><li>Maintain and expand our product design system.</li></ul>', 'Figma,UI Design,UX Research,Wireframing', '<ul><li>Bachelor’s degree in Design, Human-Computer Interaction, or related field.</li><li>5+ years of UX/UI design experience.</li><li>Strong portfolio demonstrating user-centric design solutions.</li><li>Excellent communication and presentation skills.</li></ul>', 'full-time', 'Kuala Lumpur', 'Kuala Lumpur', 'hr@nexhire.com', 'hybrid', 'RM 6,000 - RM 9,000 per month', 'http://hirelock.arjawan/job/apply.php?job_id=25', 'active', '2026-06-07 20:16:04', '2026-07-07', '1', '6000.00', '9000.00', '5', 'Bachelor Degree', '2026-07-07', 'Design', 'Aisyah Rahman', '+603-2770 1200', '40', 'Medical coverage, Dental benefit, Flexible hours, annual leave', 'http://hirelock.arjawan/job/apply.php?job_id=25', '0', '0', '2026-06-07 20:16:04', '', '', '4'),
('26', '3', 'Backend Engineer (Node.js)', '<h3>About the Role</h3><p>We are seeking a Backend Engineer skilled in Node.js to design and implement scaling APIs, database schemas, and background job processors.</p><h3>Responsibilities</h3><ul><li>Build robust backend systems and REST APIs.</li><li>Optimize database queries and system performance.</li><li>Collaborate with frontend engineers for API integration.</li></ul>', 'Node.js,Express,MongoDB,SQL,REST API', '<ul><li>Bachelor’s degree in Computer Science or related.</li><li>3+ years of experience in Node.js development.</li><li>Experience with relational and non-relational databases.</li></ul>', 'full-time', 'Selangor', 'Petaling Jaya', 'hr@technova.com', 'office', 'RM 5,500 - RM 8,500 per month', 'http://hirelock.arjawan/job/apply.php?job_id=26', 'active', '2026-06-07 20:16:04', '2026-07-07', '1', '5500.00', '8500.00', '3', 'Bachelor Degree', '2026-07-07', 'IT & Software', 'Melissa Tan', '+6012-880 7741', '0', 'Medical, EPF, SOCSO, Hybrid working options', 'http://hirelock.arjawan/job/apply.php?job_id=26', '0', '0', '2026-06-07 20:16:04', '', '', '4'),
('27', '8', 'Project Manager', '<h3>About the Role</h3><p>We are looking for an experienced Project Manager to coordinate project scope, manage sprints, and communicate progress to stakeholders.</p><h3>Responsibilities</h3><ul><li>Define project scope, goals, and deliverables.</li><li>Coordinate sprint planning and retrospective sessions.</li><li>Manage timeline, budget, and resource allocation.</li></ul>', 'Project Management,Agile,Scrum,Jira,Communication', '<ul><li>Bachelor’s degree in Business, Computer Science, or related.</li><li>4+ years of project management experience.</li><li>PMP or Scrum Master certification is a plus.</li></ul>', 'full-time', 'Johor', 'Johor Bahru', 'hr@crsv.com', 'office', 'RM 7,000 - RM 10,000 per month', 'http://hirelock.arjawan/job/apply.php?job_id=27', 'active', '2026-06-07 20:16:04', '2026-07-07', '1', '7000.00', '10000.00', '4', 'Bachelor Degree', '2026-07-07', 'Business', 'Ravin Krishnan', '+60172360480', '0', 'Medical coverage, Performance bonus, EPF, SOCSO', 'http://hirelock.arjawan/job/apply.php?job_id=27', '0', '0', '2026-06-07 20:16:04', '', '', '4'),
('28', '6', 'HR Specialist', '<h3>About the Role</h3><p>We are seeking an HR Specialist to manage end-to-end recruitment, handle employee onboarding, and support internal HR administration.</p><h3>Responsibilities</h3><ul><li>Post jobs, screen profiles, and schedule interviews.</li><li>Manage onboarding sessions and employee documentation.</li><li>Support payroll and employee relations.</li></ul>', 'Recruiting,Onboarding,HRIS,Employee Relations', '<ul><li>Bachelor’s degree in HR, Business Administration, or related.</li><li>2+ years of HR experience.</li><li>Knowledge of labor laws and HR systems.</li></ul>', 'full-time', 'Kuala Lumpur', 'KL City Centre', 'hr@obsbot.com', 'office', 'RM 4,500 - RM 6,500 per month', 'http://hirelock.arjawan/job/apply.php?job_id=28', 'active', '2026-06-07 20:16:04', '2026-07-07', '1', '4500.00', '6500.00', '2', 'Bachelor Degree', '2026-07-07', 'Administration', 'AR Jawan', '+60172360480', '0', 'Medical, Insurance, Dental coverage, EPF, SOCSO', 'http://hirelock.arjawan/job/apply.php?job_id=28', '0', '0', '2026-06-07 20:16:04', '', '', '4'),
('29', '1', 'Marketing Executive', '<h3>About the Role</h3><p>We are seeking a Marketing Executive to run digital campaigns, optimize SEO keyword performance, and generate creative social content.</p><h3>Responsibilities</h3><ul><li>Manage social media accounts and plan content calendar.</li><li>Analyze SEO keywords and implement optimization.</li><li>Track campaign metrics using Google Analytics.</li></ul>', 'SEO,Social Media,Content Creation,Google Analytics', '<ul><li>Bachelor’s degree in Marketing, Communications, or related.</li><li>1+ years of digital marketing experience.</li><li>Strong writing skills and analytical mind.</li></ul>', 'full-time', 'Penang', 'Georgetown', 'hr@nexhire.com', 'remote', 'RM 3,500 - RM 5,000 per month', 'http://hirelock.arjawan/job/apply.php?job_id=29', 'active', '2026-06-07 20:16:04', '2026-07-07', '1', '3500.00', '5000.00', '1', 'Bachelor Degree', '2026-07-07', 'Marketing', 'Aisyah Rahman', '+603-2770 1200', '100', 'Work from home allowance, Internet allowance, Medical coverage', 'http://hirelock.arjawan/job/apply.php?job_id=29', '0', '0', '2026-06-07 20:16:04', '', '', '4'),
('30', '8', 'Financial Analyst', '<h3>About the Role</h3><p>We are looking for a Financial Analyst to prepare financial models, analyze budgeting variance, and build monthly reporting packages.</p><h3>Responsibilities</h3><ul><li>Prepare accurate financial models and spreadsheets.</li><li>Support monthly budgeting and forecast processes.</li><li>Perform cost analysis and reporting.</li></ul>', 'Financial Modeling,Excel,Accounting,Financial Analysis', '<ul><li>Bachelor’s degree in Finance, Accounting, or Economics.</li><li>2+ years of corporate finance experience.</li><li>Excellent Excel and modeling skills.</li></ul>', 'full-time', 'Johor', 'Batu Pahat', 'hr@crsv.com', 'hybrid', 'RM 5,000 - RM 7,500 per month', 'http://hirelock.arjawan/job/apply.php?job_id=30', 'active', '2026-06-07 20:16:04', '2026-07-07', '1', '5000.00', '7500.00', '2', 'Bachelor Degree', '2026-07-07', 'Finance', 'Ravin Krishnan', '+60172360480', '30', 'Medical coverage, EPF, SOCSO, Professional membership sponsorships', 'http://hirelock.arjawan/job/apply.php?job_id=30', '0', '0', '2026-06-07 20:16:04', '', '', '4');

-- --------------------------------------------------------

--
-- Table structure for table `job_skills`
--

CREATE TABLE `job_skills` (
  `id` int(11) NOT NULL,
  `job_id` int(11) NOT NULL,
  `skill_name` varchar(100) NOT NULL,
  `skill_category` varchar(50) DEFAULT NULL,
  `is_required` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `job_skills`
--

-- Table structure for table `skill_categories`
--

CREATE TABLE `skill_categories` (
  `id` int(11) NOT NULL,
  `category_name` varchar(100) NOT NULL,
  `parent_category` varchar(100) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `skill_categories`
--

INSERT INTO `skill_categories` (`id`, `category_name`, `parent_category`, `description`, `is_active`, `created_at`) VALUES
(1, 'IT & Software', 'Technical', 'Information Technology and Software Development', 1, '2026-01-11 16:44:56'),
(2, 'Education', 'Non-Technical', 'Teaching and Educational roles', 1, '2026-01-11 16:44:56'),
(3, 'Business', 'Non-Technical', 'Business and Management roles', 1, '2026-01-11 16:44:56'),
(4, 'Healthcare', 'Non-Technical', 'Medical and Healthcare professions', 1, '2026-01-11 16:44:56'),
(5, 'Engineering', 'Technical', 'Engineering disciplines', 1, '2026-01-11 16:44:56'),
(6, 'Design', 'Creative', 'Design and Creative roles', 1, '2026-01-11 16:44:56'),
(7, 'Marketing', 'Business', 'Marketing and Sales', 1, '2026-01-11 16:44:56'),
(8, 'Finance', 'Business', 'Finance and Accounting', 1, '2026-01-11 16:44:56'),
(9, 'Customer Service', 'Business', 'Customer support and service', 1, '2026-01-11 16:44:56'),
(10, 'Administration', 'Business', 'Administrative roles', 1, '2026-01-11 16:44:56');

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `email` varchar(100) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('admin','hr') DEFAULT 'hr',
  `job_title` varchar(100) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL,
  `company_id` int(11) DEFAULT NULL,
  `password_attempts` int(11) DEFAULT 0,
  `last_password_attempt` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `notification_preferences` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`notification_preferences`))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `name`, `email`, `password`, `role`, `job_title`, `created_at`, `updated_at`, `company_id`, `password_attempts`, `last_password_attempt`, `deleted_at`, `is_active`, `notification_preferences`) VALUES
(1, 'DEV Admin', 'proravin30@gmail.com', '$argon2id$v=19$m=65536,t=4,p=1$eE1qV292eTd6NkdjLkpVaA$e5dnABGFWe1LuxBP8dD1FSVdtZZCxjMl6tatJVwsdwU', 'admin', NULL, '2025-10-07 15:24:35', NULL, NULL, 0, NULL, NULL, 1, NULL),
(19, 'RAVEEN KRISHNAN', 'dagiyix649@gopicta.com', '$argon2id$v=19$m=65536,t=4,p=1$MXVBdDJYN0MzUEg3QlhxRA$luVT3Fo2uu0EXtbfn/1kV4wBoXIP4kiJsnV0J5WzkKk', 'hr', NULL, '2026-01-09 08:42:38', NULL, 10, 0, NULL, NULL, 1, NULL),
(20, 'AR JAWAN', 'ci230131@student.uthm.edu.my', '$2y$12$YUgQg8b5n7RxRJIdkketc.LnfATvQveCATPx2GDSD6PC4Z5cexQja', 'hr', 'PSM 1u', '2026-01-09 08:47:44', '2026-01-10 15:03:10', 11, 0, NULL, NULL, 1, NULL),
(21, 'AISYAH HAKIM', 'iqapi@airsworld.net', '$argon2id$v=19$m=65536,t=4,p=1$ZGhqLzBuaWxhRFNJQTRJTw$rDSQ3gjlbeXs1IHYNrufUi7PKyakCEjMtpakW0FS8MQ', 'hr', NULL, '2026-01-09 08:53:34', NULL, 12, 0, NULL, NULL, 1, NULL),
(22, 'DANIEL LIM', '6i2v7@airsworld.net', '$argon2id$v=19$m=65536,t=4,p=1$SURDRVUxS3Fla282RTFmZg$FHIaODJcGXNo/Dc5z3Jg+w3TyvfTvcjDHovkJ9B7efA', 'hr', NULL, '2026-01-09 08:57:48', NULL, 13, 0, NULL, NULL, 1, NULL),
(23, 'FARIS AZMAN', '7gu5u@airsworld.net', '$argon2id$v=19$m=65536,t=4,p=1$SGFiQnAuN2pVWUx6dUpnOA$n9HiaC23zbnrf3QgmINgLrLRKoQeMixjhb8O0MdyicY', 'hr', NULL, '2026-01-10 12:03:31', NULL, 14, 0, NULL, NULL, 1, NULL);

--
-- Indexes for dumped tables
--

--
-- Indexes for table `access_requests`
--
ALTER TABLE `access_requests`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_updated_by` (`updated_by`);

--
-- Indexes for table `activity_logs`
--
ALTER TABLE `activity_logs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`);

--
-- Indexes for table `applications`
--
ALTER TABLE `applications`
  ADD PRIMARY KEY (`id`),
  ADD KEY `job_id` (`job_id`);

--
-- Indexes for table `companies`
--
ALTER TABLE `companies`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `request_id` (`request_id`),
  ADD KEY `idx_company_email_verification_token` (`email_verification_token_hash`);

--
-- Indexes for table `email_logs`
--
ALTER TABLE `email_logs`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `job_board_credentials`
--
ALTER TABLE `job_board_credentials`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_company_platform` (`company_id`,`platform`);

--
-- Indexes for table `job_postings`
--
ALTER TABLE `job_postings`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_job_company` (`company_id`),
  ADD KEY `idx_closing_status` (`closing_date`,`status`);

--
-- Indexes for table `job_skills`
--
ALTER TABLE `job_skills`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_job_skill` (`job_id`,`skill_name`);

--
-- Indexes for table `skill_categories`
--
ALTER TABLE `skill_categories`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `category_name` (`category_name`),
  ADD KEY `idx_category_active` (`category_name`,`is_active`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `email` (`email`),
  ADD KEY `company_id` (`company_id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `access_requests`
--
ALTER TABLE `access_requests`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=25;

--
-- AUTO_INCREMENT for table `activity_logs`
--
ALTER TABLE `activity_logs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=14;

--
-- AUTO_INCREMENT for table `applications`
--
ALTER TABLE `applications`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `companies`
--
ALTER TABLE `companies`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=15;

--
-- AUTO_INCREMENT for table `email_logs`
--
ALTER TABLE `email_logs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=13;

--
-- AUTO_INCREMENT for table `job_board_credentials`
--
ALTER TABLE `job_board_credentials`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `job_postings`
--
ALTER TABLE `job_postings`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=55;

--
-- AUTO_INCREMENT for table `job_skills`
--
ALTER TABLE `job_skills`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=357;

--
-- AUTO_INCREMENT for table `skill_categories`
--
ALTER TABLE `skill_categories`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=24;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `access_requests`
--
ALTER TABLE `access_requests`
  ADD CONSTRAINT `fk_updated_by` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`);

--
-- Constraints for table `activity_logs`
--
ALTER TABLE `activity_logs`
  ADD CONSTRAINT `activity_logs_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`);

--
-- Constraints for table `applications`
--
ALTER TABLE `applications`
  ADD CONSTRAINT `applications_ibfk_1` FOREIGN KEY (`job_id`) REFERENCES `job_postings` (`id`);

--
-- Constraints for table `companies`
--
ALTER TABLE `companies`
  ADD CONSTRAINT `fk_companies_request` FOREIGN KEY (`request_id`) REFERENCES `access_requests` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `job_board_credentials`
--
ALTER TABLE `job_board_credentials`
  ADD CONSTRAINT `job_board_credentials_ibfk_1` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `job_postings`
--
ALTER TABLE `job_postings`
  ADD CONSTRAINT `fk_job_company` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `job_skills`
--
ALTER TABLE `job_skills`
  ADD CONSTRAINT `job_skills_ibfk_1` FOREIGN KEY (`job_id`) REFERENCES `job_postings` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `users`
--
ALTER TABLE `users`
  ADD CONSTRAINT `users_ibfk_1` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`);
COMMIT;
SET FOREIGN_KEY_CHECKS = 1;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
