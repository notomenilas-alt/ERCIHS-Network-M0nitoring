-- =====================================================================
-- ERCIHS Network Monitoring: database schema and seed data
-- Target: MySQL 8.0.16+ or MariaDB 10.2+ (CHECK constraints are enforced)
-- Re-running this file drops and rebuilds the database from scratch.
-- =====================================================================

DROP DATABASE IF EXISTS ercihs_network;
CREATE DATABASE ercihs_network
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;
USE ercihs_network;


-- ---------------------------------------------------------------------
-- BUILDINGS
-- One row per building. Status is set automatically from device checks
-- for buildings that have monitored devices (see lib/monitor.php).
-- ---------------------------------------------------------------------
CREATE TABLE buildings (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    code            CHAR(1)      NOT NULL,              -- A, B, C, D
    name            VARCHAR(100) NOT NULL,              -- "Building A"
    status          VARCHAR(20)  NOT NULL DEFAULT 'operational',
    uptime_percent  DECIMAL(5,2) NOT NULL DEFAULT 100.00,
    updated_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP
                                 ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_buildings_code (code),
    CONSTRAINT chk_buildings_status
        CHECK (status IN ('operational', 'unstable', 'problem')),
    CONSTRAINT chk_buildings_uptime
        CHECK (uptime_percent BETWEEN 0 AND 100)
) ENGINE=InnoDB;


-- ---------------------------------------------------------------------
-- NETWORK DEVICES
-- Monitored devices (routers). Zabbix does the pinging. A device stays
-- "unknown" until Zabbix has recent results for its host.
-- ---------------------------------------------------------------------
CREATE TABLE network_devices (
    id                INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    building_id       INT UNSIGNED      NOT NULL,
    name              VARCHAR(100)      NOT NULL,         -- "Router - Building A"
    device_type       VARCHAR(30)       NOT NULL DEFAULT 'router',
    purpose           VARCHAR(255)      NULL,
    ip_address        VARCHAR(45)       NULL,             -- reference only; Zabbix uses its own interface address
    status            VARCHAR(10)       NOT NULL DEFAULT 'unknown',
    latency_ms        SMALLINT UNSIGNED NULL,             -- ping time from last check
    monitoring_status VARCHAR(10)       NOT NULL DEFAULT 'active',
    zabbix_host       VARCHAR(128)      NULL,             -- Zabbix host name; NULL = use name
    zabbix_last_clock INT UNSIGNED      NULL,             -- newest Zabbix result imported
    last_checked_at   DATETIME          NULL,
    last_seen_at      DATETIME          NULL,             -- last time it answered
    PRIMARY KEY (id),
    KEY idx_devices_building (building_id),
    CONSTRAINT fk_devices_building
        FOREIGN KEY (building_id) REFERENCES buildings (id) ON DELETE CASCADE,
    CONSTRAINT chk_devices_status
        CHECK (status IN ('online', 'offline', 'unstable', 'unknown')),
    CONSTRAINT chk_devices_monitoring
        CHECK (monitoring_status IN ('active', 'inactive'))
) ENGINE=InnoDB;


-- ---------------------------------------------------------------------
-- DEVICE CHECKS
-- One row per Zabbix ping result. Used for uptime and the Unstable rule.
-- ---------------------------------------------------------------------
CREATE TABLE device_checks (
    id          BIGINT UNSIGNED   NOT NULL AUTO_INCREMENT,
    device_id   INT UNSIGNED      NOT NULL,
    status      VARCHAR(10)       NOT NULL,
    latency_ms  SMALLINT UNSIGNED NULL,
    checked_at  DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_checks_device_time (device_id, checked_at),
    CONSTRAINT fk_checks_device
        FOREIGN KEY (device_id) REFERENCES network_devices (id) ON DELETE CASCADE,
    CONSTRAINT chk_checks_status
        CHECK (status IN ('online', 'offline'))
) ENGINE=InnoDB;


-- ---------------------------------------------------------------------
-- CABLE RECORDS
-- The source pages give only month and year for inspections, so the
-- day is stored as the 1st. Display the month and year only.
-- ---------------------------------------------------------------------
CREATE TABLE cable_records (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    building_id     INT UNSIGNED NOT NULL,
    cable_type      VARCHAR(50)  NOT NULL DEFAULT 'Ethernet Cable',
    location        VARCHAR(150) NOT NULL,
    status          VARCHAR(20)  NOT NULL DEFAULT 'good',
    last_inspection DATE         NULL,
    next_inspection DATE         NULL,
    notes           TEXT         NULL,
    PRIMARY KEY (id),
    KEY idx_cable_building (building_id),
    CONSTRAINT fk_cable_building
        FOREIGN KEY (building_id) REFERENCES buildings (id) ON DELETE CASCADE,
    CONSTRAINT chk_cable_status
        CHECK (status IN ('good', 'fair', 'poor', 'needs_repair'))
) ENGINE=InnoDB;


-- ---------------------------------------------------------------------
-- ADVISORIES
-- Network alerts shown on the Advisories section. building_id NULL
-- means the advisory applies to all monitored areas.
-- ---------------------------------------------------------------------
CREATE TABLE advisories (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    building_id  INT UNSIGNED NULL,
    title        VARCHAR(150) NOT NULL,
    message      TEXT         NOT NULL,
    severity     VARCHAR(10)  NOT NULL DEFAULT 'info',
    is_active    TINYINT(1)   NOT NULL DEFAULT 1,
    created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    resolved_at  DATETIME     NULL,
    PRIMARY KEY (id),
    KEY idx_advisories_active (is_active, created_at),
    CONSTRAINT fk_advisories_building
        FOREIGN KEY (building_id) REFERENCES buildings (id) ON DELETE SET NULL,
    CONSTRAINT chk_advisories_severity
        CHECK (severity IN ('info', 'warning', 'critical'))
) ENGINE=InnoDB;


-- ---------------------------------------------------------------------
-- TROUBLESHOOTING STEPS
-- Steps for the Help Center (Wi-Fi, Router, Cable).
-- ---------------------------------------------------------------------
CREATE TABLE troubleshooting_steps (
    id           INT UNSIGNED     NOT NULL AUTO_INCREMENT,
    category     VARCHAR(20)      NOT NULL,              -- Wi-Fi, Router, Cable
    step_number  TINYINT UNSIGNED NOT NULL,
    instruction  VARCHAR(255)     NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_troubleshooting_step (category, step_number),
    CONSTRAINT chk_troubleshooting_category
        CHECK (category IN ('Wi-Fi', 'Router', 'Cable'))
) ENGINE=InnoDB;


-- ---------------------------------------------------------------------
-- MAINTENANCE STEPS
-- The four steps on the Maintenance Guide page.
-- ---------------------------------------------------------------------
CREATE TABLE maintenance_steps (
    step_number  TINYINT UNSIGNED NOT NULL,
    title        VARCHAR(100)     NOT NULL,
    description  TEXT             NOT NULL,
    PRIMARY KEY (step_number)
) ENGINE=InnoDB;


-- ---------------------------------------------------------------------
-- ADMIN ACCOUNTS
-- Passwords are stored as hashes made by PHP's password_hash(). Create
-- the first account with: php bin/create_admin.php
-- ---------------------------------------------------------------------
CREATE TABLE admin_users (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    username      VARCHAR(50)  NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_login_at DATETIME     NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_admin_username (username)
) ENGINE=InnoDB;


-- ---------------------------------------------------------------------
-- LOGIN ATTEMPTS
-- Used to slow down password guessing. The app deletes rows older than
-- one day.
-- ---------------------------------------------------------------------
CREATE TABLE login_attempts (
    id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    ip_address   VARCHAR(45)     NOT NULL,
    succeeded    TINYINT(1)      NOT NULL DEFAULT 0,
    attempted_at DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_login_ip_time (ip_address, attempted_at)
) ENGINE=InnoDB;


-- ---------------------------------------------------------------------
-- VIEWS
-- ---------------------------------------------------------------------

-- Each device with its building. IP addresses are left out on purpose:
-- this view feeds public pages.
CREATE VIEW v_device_status AS
SELECT d.id,
       d.name,
       b.code AS building_code,
       b.name AS building_name,
       d.device_type,
       d.purpose,
       d.status,
       d.latency_ms,
       d.monitoring_status,
       d.last_checked_at,
       d.last_seen_at
FROM network_devices d
JOIN buildings b ON b.id = d.building_id;

-- One row giving the overall status shown in the home page banner.
-- Problem outranks unstable; otherwise the network is normal.
CREATE VIEW v_overall_status AS
SELECT CASE
           WHEN SUM(status = 'problem')  > 0 THEN 'PROBLEM DETECTED'
           WHEN SUM(status = 'unstable') > 0 THEN 'UNSTABLE'
           ELSE 'NETWORK NORMAL'
       END AS overall_status,
       COUNT(*)                           AS buildings_total,
       SUM(status = 'operational')        AS buildings_operational
FROM buildings;


-- =====================================================================
-- SEED DATA
-- Taken from the existing pages. Nothing is invented: routers have no
-- IP address yet, so they start as "unknown" and are not pinged until
-- one is added. Buildings B and D have no cable records or routers.
-- =====================================================================

INSERT INTO buildings (code, name) VALUES
    ('A', 'Building A'),
    ('B', 'Building B'),
    ('C', 'Building C'),
    ('D', 'Building D');

INSERT INTO network_devices
    (building_id, name, device_type, purpose, status, monitoring_status)
VALUES
    ((SELECT id FROM buildings WHERE code = 'A'), 'Router - Building A', 'router',
     'Provides network connectivity to monitored areas.', 'unknown', 'active'),
    ((SELECT id FROM buildings WHERE code = 'C'), 'Router - Building C', 'router',
     'Provides network connectivity to monitored areas.', 'unknown', 'active');

INSERT INTO cable_records
    (building_id, location, status, last_inspection, next_inspection)
VALUES
    ((SELECT id FROM buildings WHERE code = 'A'), 'Faculty Offices',
     'good', '2026-09-01', '2026-12-01'),
    ((SELECT id FROM buildings WHERE code = 'C'), 'Computer Laboratories',
     'good', '2026-09-01', '2026-12-01');

INSERT INTO advisories (building_id, title, message, severity, is_active)
VALUES
    (NULL, 'All monitored areas are operational',
     'No major network problems have been detected in the monitored areas.',
     'info', 1);

INSERT INTO troubleshooting_steps (category, step_number, instruction) VALUES
    ('Wi-Fi', 1, 'Check if Wi-Fi is enabled.'),
    ('Wi-Fi', 2, 'Check if other devices can connect.'),
    ('Wi-Fi', 3, 'Move closer to the access point.'),
    ('Wi-Fi', 4, 'If the problem continues, report it to the IT personnel.'),
    ('Router', 1, 'Check if the router has power.'),
    ('Router', 2, 'Check the router indicator lights.'),
    ('Router', 3, 'Check if the network cable is connected properly.'),
    ('Router', 4, 'Report the issue if the router remains offline.'),
    ('Cable', 1, 'Check if the cable is connected properly.'),
    ('Cable', 2, 'Check for visible cable damage.'),
    ('Cable', 3, 'Do not force damaged cables into ports.'),
    ('Cable', 4, 'Report the cable for inspection.');

INSERT INTO maintenance_steps (step_number, title, description) VALUES
    (1, 'Check the Router',
     'Check if the router has power and if its indicator lights are working normally.'),
    (2, 'Check Network Cables',
     'Make sure the Ethernet cables are properly connected. Check for visible damage or loose connections.'),
    (3, 'Check the Network Connection',
     'Check whether other devices can connect to the network. This can help determine if the problem affects one device or the whole network.'),
    (4, 'Report the Problem',
     'If the problem continues, report it to the school''s IT or network personnel for further checking.');
