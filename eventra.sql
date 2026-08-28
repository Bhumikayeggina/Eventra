-- ================================================================
--  EVENTRA v1.0 — Complete Database Schema
--  DBS Lab Project — MySQL 8.0+
--  Covers: DDL, Integrity Constraints, Intermediate SQL,
--          Complex Queries, ER Model, PL/SQL, Cursors,
--          Procedures, Functions, Packages (via Stored Procs),
--          Triggers
-- ================================================================

CREATE DATABASE IF NOT EXISTS eventra
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;
USE eventra;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS feedback_answers;
DROP TABLE IF EXISTS feedback_responses;
DROP TABLE IF EXISTS feedback_options;
DROP TABLE IF EXISTS feedback_questions;
DROP TABLE IF EXISTS attendance_sessions;
DROP TABLE IF EXISTS attendance_records;
DROP TABLE IF EXISTS event_reminders;
DROP TABLE IF EXISTS att_form_questions;
DROP TABLE IF EXISTS walk_in_attendance;
DROP TABLE IF EXISTS response_answers;
DROP TABLE IF EXISTS responses;
DROP TABLE IF EXISTS question_options;
DROP TABLE IF EXISTS form_questions;
DROP TABLE IF EXISTS forms;
DROP TABLE IF EXISTS event_eligibility;
DROP TABLE IF EXISTS event_organizers;
DROP TABLE IF EXISTS event_summaries;
DROP TABLE IF EXISTS events;
DROP TABLE IF EXISTS users;
DROP TABLE IF EXISTS audit_log;
DROP TABLE IF EXISTS notification_log;
SET FOREIGN_KEY_CHECKS = 1;

-- ================================================================
--  1. USERS
-- ================================================================
CREATE TABLE users (
    user_id       INT            NOT NULL AUTO_INCREMENT,
    name          VARCHAR(100)   NOT NULL,
    email         VARCHAR(150)   NOT NULL,
    password_hash VARCHAR(255)   NOT NULL,
    role          ENUM('organizer','participant') NOT NULL DEFAULT 'participant',
    -- Participant profile fields
    reg_number    VARCHAR(30)    DEFAULT NULL,   -- Registration/USN
    phone         VARCHAR(15)    DEFAULT NULL,
    role_type     ENUM('student','faculty','administration') DEFAULT 'student',
    branch        VARCHAR(50)    DEFAULT NULL,
    year_of_study YEAR           DEFAULT NULL,
    section       VARCHAR(10)    DEFAULT NULL,
    school        VARCHAR(100)   DEFAULT NULL,
    designation   VARCHAR(100)   DEFAULT NULL,
    admin_title   VARCHAR(150)   DEFAULT NULL,
    college_email VARCHAR(150)   DEFAULT NULL,   -- institutional email
    avatar_color  VARCHAR(20)    DEFAULT '#6366f1',
    is_active     TINYINT(1)     NOT NULL DEFAULT 1,
    created_at    TIMESTAMP      DEFAULT CURRENT_TIMESTAMP,
    -- INTEGRITY CONSTRAINTS
    CONSTRAINT pk_users        PRIMARY KEY (user_id),
    CONSTRAINT uq_users_email  UNIQUE (email),
    CONSTRAINT chk_users_phone CHECK (phone REGEXP '^[0-9+\\-\\s]{7,15}$' OR phone IS NULL)
);

-- ================================================================
--  2. EVENTS
-- ================================================================
CREATE TABLE events (
    event_id            INT          NOT NULL AUTO_INCREMENT,
    title               VARCHAR(200) NOT NULL,
    description         TEXT,
    event_type          ENUM('workshop','seminar','hackathon','cultural','sports','fest','webinar','other') NOT NULL DEFAULT 'other',
    venue               VARCHAR(200) DEFAULT NULL,
    event_date          DATE         NOT NULL,
    start_time          TIME         NOT NULL,
    end_time            TIME         DEFAULT NULL,
    banner_color        VARCHAR(20)  DEFAULT '#6366f1',
    -- Registration settings
    requires_registration TINYINT(1) NOT NULL DEFAULT 1,
    registration_open   TINYINT(1)   NOT NULL DEFAULT 1,
    registration_deadline DATETIME   DEFAULT NULL,
    max_registrations   INT          DEFAULT NULL,
    -- Attendance settings
    attendance_mode     ENUM('qr','manual','both') NOT NULL DEFAULT 'manual',
    allow_walkin        TINYINT(1)   NOT NULL DEFAULT 0,  -- walk-in without pre-reg
    -- Status
    status              ENUM('draft','published','ongoing','completed','cancelled') NOT NULL DEFAULT 'draft',
    is_closed           TINYINT(1)   NOT NULL DEFAULT 0,
    -- Feedback
    feedback_enabled    TINYINT(1)   NOT NULL DEFAULT 0,
    feedback_open       TINYINT(1)   NOT NULL DEFAULT 0,
    feedback_closes_at  DATETIME     DEFAULT NULL,  -- auto = event_date + 1 day
    -- Metadata
    created_by          INT          NOT NULL,
    created_at          TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    updated_at          TIMESTAMP    DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    -- CONSTRAINTS
    CONSTRAINT pk_events PRIMARY KEY (event_id),
    CONSTRAINT fk_events_creator FOREIGN KEY (created_by) REFERENCES users(user_id) ON DELETE RESTRICT,
    CONSTRAINT chk_event_dates CHECK (end_time IS NULL OR end_time >= start_time),
    CONSTRAINT chk_event_reg CHECK (max_registrations IS NULL OR max_registrations > 0)
);

-- ================================================================
--  3. EVENT ORGANIZERS (supports co-organizers)
-- ================================================================
CREATE TABLE event_organizers (
    id           INT       NOT NULL AUTO_INCREMENT,
    event_id     INT       NOT NULL,
    user_id      INT       NOT NULL,
    role         ENUM('primary','co-organizer') NOT NULL DEFAULT 'co-organizer',
    added_at     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT pk_event_organizers   PRIMARY KEY (id),
    CONSTRAINT uq_event_organizer    UNIQUE (event_id, user_id),
    CONSTRAINT fk_eo_event  FOREIGN KEY (event_id) REFERENCES events(event_id) ON DELETE CASCADE,
    CONSTRAINT fk_eo_user   FOREIGN KEY (user_id)  REFERENCES users(user_id)   ON DELETE CASCADE
);

-- ================================================================
--  4. EVENT ELIGIBILITY
--  NULL field = "any". User matches if AT LEAST ONE row matches.
-- ================================================================
CREATE TABLE event_eligibility (
    eligibility_id INT         NOT NULL AUTO_INCREMENT,
    event_id       INT         NOT NULL,
    role_type      VARCHAR(30) DEFAULT NULL,
    branch         VARCHAR(50) DEFAULT NULL,
    year_of_study  YEAR        DEFAULT NULL,
    section        VARCHAR(10) DEFAULT NULL,
    school         VARCHAR(100) DEFAULT NULL,
    designation    VARCHAR(100) DEFAULT NULL,
    admin_title    VARCHAR(150) DEFAULT NULL,
    CONSTRAINT pk_eligibility PRIMARY KEY (eligibility_id),
    CONSTRAINT fk_elig_event  FOREIGN KEY (event_id) REFERENCES events(event_id) ON DELETE CASCADE
);

-- ================================================================
--  5. REGISTRATION FORMS (one per event)
-- ================================================================
CREATE TABLE forms (
    form_id      INT          NOT NULL AUTO_INCREMENT,
    event_id     INT          NOT NULL,
    form_title   VARCHAR(200) NOT NULL DEFAULT 'Registration Form',
    form_desc    TEXT         DEFAULT NULL,
    banner_color VARCHAR(20)  DEFAULT NULL,
    allow_anonymous TINYINT(1) NOT NULL DEFAULT 0,
    CONSTRAINT pk_forms      PRIMARY KEY (form_id),
    CONSTRAINT uq_forms      UNIQUE (event_id),
    CONSTRAINT fk_forms_event FOREIGN KEY (event_id) REFERENCES events(event_id) ON DELETE CASCADE
);

-- ================================================================
--  6. FORM QUESTIONS
-- ================================================================
CREATE TABLE form_questions (
    question_id   INT         NOT NULL AUTO_INCREMENT,
    form_id       INT         NOT NULL,
    question_text TEXT        NOT NULL,
    question_type ENUM('text','paragraph','mcq','checkbox','rating',
                       'dropdown','date','time','number','email',
                       'phone','section_break') NOT NULL DEFAULT 'text',
    placeholder   VARCHAR(200) DEFAULT NULL,
    helper_text   VARCHAR(300) DEFAULT NULL,
    is_required   TINYINT(1)  NOT NULL DEFAULT 1,
    sort_order    INT         NOT NULL DEFAULT 0,
    validation    TEXT        DEFAULT NULL,   -- JSON: {min,max,regex}
    visible_roles VARCHAR(100) DEFAULT NULL,  -- comma-sep roles
    CONSTRAINT pk_fq   PRIMARY KEY (question_id),
    CONSTRAINT fk_fq_form FOREIGN KEY (form_id) REFERENCES forms(form_id) ON DELETE CASCADE
);

-- ================================================================
--  7. QUESTION OPTIONS
-- ================================================================
CREATE TABLE question_options (
    option_id   INT          NOT NULL AUTO_INCREMENT,
    question_id INT          NOT NULL,
    option_text VARCHAR(300) NOT NULL,
    sort_order  INT          NOT NULL DEFAULT 0,
    CONSTRAINT pk_qo  PRIMARY KEY (option_id),
    CONSTRAINT fk_qo_question FOREIGN KEY (question_id) REFERENCES form_questions(question_id) ON DELETE CASCADE
);

-- ================================================================
--  8. RESPONSES (registration submissions)
-- ================================================================
CREATE TABLE responses (
    response_id    INT          NOT NULL AUTO_INCREMENT,
    event_id       INT          NOT NULL,
    user_id        INT          DEFAULT NULL,   -- NULL = anonymous
    guest_name     VARCHAR(100) DEFAULT NULL,
    guest_email    VARCHAR(150) DEFAULT NULL,
    submitted_at   TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    time_taken_sec INT          DEFAULT NULL,
    CONSTRAINT pk_responses PRIMARY KEY (response_id),
    CONSTRAINT uq_response  UNIQUE (event_id, user_id),
    CONSTRAINT fk_resp_event FOREIGN KEY (event_id) REFERENCES events(event_id) ON DELETE CASCADE,
    CONSTRAINT fk_resp_user  FOREIGN KEY (user_id)  REFERENCES users(user_id)   ON DELETE SET NULL
);

-- ================================================================
--  9. RESPONSE ANSWERS
-- ================================================================
CREATE TABLE response_answers (
    answer_id   INT  NOT NULL AUTO_INCREMENT,
    response_id INT  NOT NULL,
    question_id INT  NOT NULL,
    answer_text TEXT,
    CONSTRAINT pk_ra   PRIMARY KEY (answer_id),
    CONSTRAINT fk_ra_resp FOREIGN KEY (response_id) REFERENCES responses(response_id) ON DELETE CASCADE,
    CONSTRAINT fk_ra_ques FOREIGN KEY (question_id) REFERENCES form_questions(question_id) ON DELETE CASCADE
);

-- ================================================================
--  10. ATTENDANCE SESSIONS
--  Each QR scan session = one row. Multiple sessions per event
--  allowed (solves QR-sharing: each session gets a unique token,
--  and marks the session invalid once organizer closes it).
-- ================================================================
CREATE TABLE attendance_sessions (
    session_id    INT          NOT NULL AUTO_INCREMENT,
    event_id      INT          NOT NULL,
    session_name  VARCHAR(100) DEFAULT 'Attendance',  -- e.g. "Day 1 Morning"
    session_token VARCHAR(64)  NOT NULL,               -- unique per session (prevents QR photo reuse)
    token_expires DATETIME     NOT NULL,               -- token expires after N minutes
    is_active     TINYINT(1)   NOT NULL DEFAULT 1,     -- organizer can close it
    allow_walkin  TINYINT(1)   NOT NULL DEFAULT 0,     -- walk-in QR (no pre-reg)
    created_by    INT          NOT NULL,
    created_at    TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    closed_at     DATETIME     DEFAULT NULL,
    CONSTRAINT pk_att_sess PRIMARY KEY (session_id),
    CONSTRAINT uq_att_token UNIQUE (session_token),
    CONSTRAINT fk_as_event   FOREIGN KEY (event_id)   REFERENCES events(event_id) ON DELETE CASCADE,
    CONSTRAINT fk_as_creator FOREIGN KEY (created_by) REFERENCES users(user_id)   ON DELETE RESTRICT
);

-- ================================================================
--  11. ATTENDANCE RECORDS (pre-registered participants)
-- ================================================================
CREATE TABLE attendance_records (
    record_id    INT       NOT NULL AUTO_INCREMENT,
    session_id   INT       NOT NULL,
    event_id     INT       NOT NULL,
    user_id      INT       NOT NULL,
    status       ENUM('present','absent','late') NOT NULL DEFAULT 'absent',
    marked_via   ENUM('qr','manual','auto') NOT NULL DEFAULT 'manual',
    marked_at    DATETIME  DEFAULT NULL,
    marked_by    INT       DEFAULT NULL,  -- organizer who manually marked
    CONSTRAINT pk_att_rec PRIMARY KEY (record_id),
    CONSTRAINT uq_att_rec UNIQUE (session_id, user_id),
    CONSTRAINT fk_ar_session FOREIGN KEY (session_id) REFERENCES attendance_sessions(session_id) ON DELETE CASCADE,
    CONSTRAINT fk_ar_event   FOREIGN KEY (event_id)   REFERENCES events(event_id) ON DELETE CASCADE,
    CONSTRAINT fk_ar_user    FOREIGN KEY (user_id)    REFERENCES users(user_id)   ON DELETE CASCADE,
    CONSTRAINT fk_ar_marker  FOREIGN KEY (marked_by)  REFERENCES users(user_id)   ON DELETE SET NULL
);

-- ================================================================
--  12. WALK-IN ATTENDANCE (no pre-registration, collected via QR form)
-- ================================================================
CREATE TABLE walk_in_attendance (
    walkin_id    INT          NOT NULL AUTO_INCREMENT,
    session_id   INT          NOT NULL,
    event_id     INT          NOT NULL,
    full_name    VARCHAR(100) NOT NULL,
    reg_number   VARCHAR(30)  DEFAULT NULL,
    phone        VARCHAR(15)  DEFAULT NULL,
    branch       VARCHAR(50)  DEFAULT NULL,
    college_email VARCHAR(150) DEFAULT NULL,
    personal_email VARCHAR(150) DEFAULT NULL,
    learner_id   VARCHAR(30)  DEFAULT NULL,
    added_manually TINYINT(1) NOT NULL DEFAULT 0,  -- 1 = organizer typed manually
    scan_token   VARCHAR(64)  NOT NULL,   -- one-time use token per scan
    scanned_at   TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT pk_walkin PRIMARY KEY (walkin_id),
    CONSTRAINT uq_walkin_token UNIQUE (scan_token),   -- prevents replay
    CONSTRAINT fk_wi_session FOREIGN KEY (session_id) REFERENCES attendance_sessions(session_id) ON DELETE CASCADE,
    CONSTRAINT fk_wi_event   FOREIGN KEY (event_id)   REFERENCES events(event_id) ON DELETE CASCADE
);

-- ================================================================
--  EVENT REMINDERS (walk-in events — shows in My Events tab)
-- ================================================================
CREATE TABLE event_reminders (
    reminder_id INT          NOT NULL AUTO_INCREMENT,
    event_id    INT          NOT NULL,
    user_id     INT          NOT NULL,
    remind_at   DATETIME     NOT NULL,
    created_at  TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT pk_reminders PRIMARY KEY (reminder_id),
    CONSTRAINT uq_reminder  UNIQUE (event_id, user_id),
    CONSTRAINT fk_rem_event FOREIGN KEY (event_id) REFERENCES events(event_id) ON DELETE CASCADE,
    CONSTRAINT fk_rem_user  FOREIGN KEY (user_id)  REFERENCES users(user_id)   ON DELETE CASCADE
);


-- ================================================================
--  12b. ATTENDANCE FORM QUESTIONS (custom QR form per session)
--  Organizer can customise the walk-in QR form.
--  If none defined, the default fixed form is used.
-- ================================================================
CREATE TABLE att_form_questions (
    aq_id         INT         NOT NULL AUTO_INCREMENT,
    event_id      INT         NOT NULL,
    question_text TEXT        NOT NULL,
    field_key     VARCHAR(50) NOT NULL,   -- maps to walk_in_attendance column or extra JSON
    question_type ENUM('text','number','email','phone','dropdown') NOT NULL DEFAULT 'text',
    is_required   TINYINT(1)  NOT NULL DEFAULT 1,
    sort_order    INT         NOT NULL DEFAULT 0,
    placeholder   VARCHAR(200) DEFAULT NULL,
    CONSTRAINT pk_aqf PRIMARY KEY (aq_id),
    CONSTRAINT fk_aqf_event FOREIGN KEY (event_id) REFERENCES events(event_id) ON DELETE CASCADE
);


-- ================================================================
--  13. FEEDBACK FORMS (separate from registration forms)
-- ================================================================
CREATE TABLE feedback_questions (
    fq_id         INT         NOT NULL AUTO_INCREMENT,
    event_id      INT         NOT NULL,
    question_text TEXT        NOT NULL,
    question_type ENUM('text','rating','mcq','checkbox') NOT NULL DEFAULT 'rating',
    sort_order    INT         NOT NULL DEFAULT 0,
    is_required   TINYINT(1)  NOT NULL DEFAULT 1,
    CONSTRAINT pk_fbq  PRIMARY KEY (fq_id),
    CONSTRAINT fk_fbq_event FOREIGN KEY (event_id) REFERENCES events(event_id) ON DELETE CASCADE
);

CREATE TABLE feedback_responses (
    fb_response_id INT       NOT NULL AUTO_INCREMENT,
    event_id       INT       NOT NULL,
    user_id        INT       DEFAULT NULL,
    submitted_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    overall_rating TINYINT   DEFAULT NULL CHECK (overall_rating BETWEEN 1 AND 5),
    CONSTRAINT pk_fbr  PRIMARY KEY (fb_response_id),
    CONSTRAINT uq_fbr  UNIQUE (event_id, user_id),
    CONSTRAINT fk_fbr_event FOREIGN KEY (event_id) REFERENCES events(event_id) ON DELETE CASCADE,
    CONSTRAINT fk_fbr_user  FOREIGN KEY (user_id)  REFERENCES users(user_id)   ON DELETE SET NULL
);

CREATE TABLE feedback_answers (
    fba_id         INT  NOT NULL AUTO_INCREMENT,
    fb_response_id INT  NOT NULL,
    fq_id          INT  NOT NULL,
    answer_text    TEXT,
    CONSTRAINT pk_fba PRIMARY KEY (fba_id),
    CONSTRAINT fk_fba_resp FOREIGN KEY (fb_response_id) REFERENCES feedback_responses(fb_response_id) ON DELETE CASCADE,
    CONSTRAINT fk_fba_ques FOREIGN KEY (fq_id) REFERENCES feedback_questions(fq_id) ON DELETE CASCADE
);

-- ================================================================
--  13b. FEEDBACK OPTIONS
-- ================================================================
CREATE TABLE feedback_options (
    option_id   INT          NOT NULL AUTO_INCREMENT,
    fq_id       INT          NOT NULL,
    option_text VARCHAR(300) NOT NULL,
    sort_order  INT          NOT NULL DEFAULT 0,
    CONSTRAINT pk_fbo  PRIMARY KEY (option_id),
    CONSTRAINT fk_fbo_fq FOREIGN KEY (fq_id) REFERENCES feedback_questions(fq_id) ON DELETE CASCADE
);

-- ================================================================
--  14. SUMMARY CONFIGS (public stats visibility)
-- ================================================================
CREATE TABLE event_summaries (
    summary_id          INT NOT NULL AUTO_INCREMENT,
    event_id            INT NOT NULL,
    question_id         INT DEFAULT NULL,
    summary_type        ENUM('count','average','distribution') NOT NULL DEFAULT 'count',
    is_public           TINYINT(1) NOT NULL DEFAULT 0,
    show_after_deadline TINYINT(1) NOT NULL DEFAULT 0,
    CONSTRAINT pk_summ PRIMARY KEY (summary_id),
    CONSTRAINT fk_summ_event FOREIGN KEY (event_id) REFERENCES events(event_id) ON DELETE CASCADE,
    CONSTRAINT fk_summ_ques  FOREIGN KEY (question_id) REFERENCES form_questions(question_id) ON DELETE SET NULL
);

-- ================================================================
--  15. AUDIT LOG
-- ================================================================
CREATE TABLE audit_log (
    log_id      INT          NOT NULL AUTO_INCREMENT,
    event_id    INT          DEFAULT NULL,
    user_id     INT          DEFAULT NULL,
    action      VARCHAR(100) NOT NULL,
    detail      TEXT         DEFAULT NULL,
    created_at  TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT pk_audit PRIMARY KEY (log_id)
);

-- ================================================================
--  16. NOTIFICATION LOG
-- ================================================================
CREATE TABLE notification_log (
    notif_id    INT          NOT NULL AUTO_INCREMENT,
    event_id    INT          NOT NULL,
    user_id     INT          NOT NULL,
    type        VARCHAR(50)  NOT NULL,   -- 'invite','reminder','feedback_request'
    sent_at     TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT pk_notif PRIMARY KEY (notif_id),
    CONSTRAINT fk_notif_event FOREIGN KEY (event_id) REFERENCES events(event_id) ON DELETE CASCADE,
    CONSTRAINT fk_notif_user  FOREIGN KEY (user_id)  REFERENCES users(user_id)   ON DELETE CASCADE
);


-- ================================================================
--  VIEWS
-- ================================================================

-- View: Event summary with registration + attendance counts
CREATE OR REPLACE VIEW v_event_summary AS
SELECT
    e.event_id,
    e.title,
    e.event_type,
    e.venue,
    e.event_date,
    e.start_time,
    e.end_time,
    e.status,
    e.requires_registration,
    e.allow_walkin,
    e.attendance_mode,
    e.feedback_enabled,
    e.feedback_open,
    e.banner_color,
    e.created_by,
    u.name        AS organizer_name,
    COUNT(DISTINCT r.response_id)  AS total_registered,
    e.max_registrations,
    SUM(CASE WHEN ar.status = 'present' THEN 1 ELSE 0 END) AS total_present,
    COUNT(DISTINCT wi.walkin_id)   AS total_walkins,
    COUNT(DISTINCT fb.fb_response_id) AS total_feedback,
    ROUND(AVG(fb.overall_rating), 2)      AS avg_rating
FROM events e
JOIN users u ON u.user_id = e.created_by
LEFT JOIN responses r ON r.event_id = e.event_id
LEFT JOIN attendance_sessions ats ON ats.event_id = e.event_id
LEFT JOIN attendance_records ar ON ar.session_id = ats.session_id
LEFT JOIN walk_in_attendance wi ON wi.event_id = e.event_id
LEFT JOIN feedback_responses fb ON fb.event_id = e.event_id
GROUP BY e.event_id, e.title, e.event_type, e.venue, e.event_date,
         e.start_time, e.end_time, e.status, e.requires_registration,
         e.allow_walkin, e.attendance_mode, e.feedback_enabled,
         e.feedback_open, e.banner_color, e.created_by, u.name;

-- View: Participant event dashboard (shows registration + attendance status)
CREATE OR REPLACE VIEW v_participant_events AS
SELECT
    e.event_id,
    e.title,
    e.event_type,
    e.venue,
    e.event_date,
    e.start_time,
    e.status,
    e.requires_registration,
    e.allow_walkin,
    e.registration_open,
    e.feedback_enabled,
    e.feedback_open,
    e.banner_color,
    r.user_id            AS participant_id,
    r.response_id        AS registration_id,
    r.submitted_at       AS registered_at,
    ar.status            AS attendance_status,
    ar.marked_via,
    fb.fb_response_id    AS feedback_submitted
FROM events e
LEFT JOIN responses r      ON r.event_id = e.event_id
LEFT JOIN attendance_sessions ats ON ats.event_id = e.event_id AND ats.is_active = 0
LEFT JOIN attendance_records ar   ON ar.session_id = ats.session_id AND ar.user_id = r.user_id
LEFT JOIN feedback_responses fb   ON fb.event_id = e.event_id AND fb.user_id = r.user_id
WHERE e.status != 'cancelled';

-- View: Attendance roster for a session
CREATE OR REPLACE VIEW v_attendance_roster AS
SELECT
    ats.session_id,
    ats.event_id,
    ats.session_name,
    ats.is_active,
    ats.allow_walkin,
    ats.created_at    AS session_created,
    ats.token_expires,
    u.user_id,
    u.name,
    u.email,
    u.reg_number,
    u.branch,
    u.year_of_study,
    u.section,
    ar.status         AS attendance_status,
    ar.marked_via,
    ar.marked_at
FROM attendance_sessions ats
JOIN events e ON e.event_id = ats.event_id
JOIN responses r ON r.event_id = ats.event_id
JOIN users u ON u.user_id = r.user_id
LEFT JOIN attendance_records ar ON ar.session_id = ats.session_id AND ar.user_id = u.user_id;


-- ================================================================
--  STORED FUNCTIONS
-- ================================================================
DELIMITER $$
 
-- Function: Check if registration is open for an event
CREATE FUNCTION fn_registration_open(p_event_id INT)
RETURNS TINYINT
DETERMINISTIC
READS SQL DATA
BEGIN
    DECLARE v_open TINYINT DEFAULT 0;
    DECLARE v_deadline DATETIME;
    DECLARE v_max INT;
    DECLARE v_count INT;
    DECLARE v_status VARCHAR(20);
    DECLARE v_reg_open TINYINT;
 
    SELECT registration_open, registration_deadline, max_registrations, status
    INTO v_reg_open, v_deadline, v_max, v_status
    FROM events WHERE event_id = p_event_id;
 
    IF v_status NOT IN ('published','ongoing') THEN
        RETURN 0;
    END IF;
    IF v_reg_open = 0 THEN
        RETURN 0;
    END IF;
    IF v_deadline IS NOT NULL AND v_deadline < NOW() THEN
        RETURN 0;
    END IF;
    -- Auto-close 10 minutes before event start if no explicit deadline set
    IF v_deadline IS NULL THEN
        SELECT event_date, start_time INTO @ev_date, @ev_time
        FROM events WHERE event_id = p_event_id;
        SET @ev_start = TIMESTAMP(@ev_date, @ev_time);
        IF @ev_start IS NOT NULL AND NOW() >= TIMESTAMPADD(MINUTE, -10, @ev_start) THEN
            RETURN 0;
        END IF;
    END IF;
    IF v_max IS NOT NULL THEN
        SELECT COUNT(*) INTO v_count FROM responses WHERE event_id = p_event_id;
        IF v_count >= v_max THEN
            RETURN 0;
        END IF;
    END IF;
    RETURN 1;
END$$
 
-- Function: Check if a user is eligible for an event
CREATE FUNCTION fn_user_eligible(p_event_id INT, p_user_id INT)
RETURNS TINYINT
DETERMINISTIC
READS SQL DATA
BEGIN
    DECLARE v_count INT DEFAULT 0;
    DECLARE v_rules INT DEFAULT 0;
    DECLARE v_role VARCHAR(30);
    DECLARE v_branch VARCHAR(50);
    DECLARE v_year YEAR;
    DECLARE v_section VARCHAR(10);
    DECLARE v_school VARCHAR(100);
    DECLARE v_designation VARCHAR(100);
    DECLARE v_admin_title VARCHAR(150);
 
    -- Get user profile
    SELECT role_type, branch, year_of_study, section, school, designation, admin_title
    INTO v_role, v_branch, v_year, v_section, v_school, v_designation, v_admin_title
    FROM users WHERE user_id = p_user_id;
 
    -- Count rules
    SELECT COUNT(*) INTO v_rules FROM event_eligibility WHERE event_id = p_event_id;
    IF v_rules = 0 THEN RETURN 1; END IF;  -- No rules = open to all
 
    -- Check if user matches at least one rule
    SELECT COUNT(*) INTO v_count
    FROM event_eligibility
    WHERE event_id = p_event_id
      AND (role_type    IS NULL OR role_type    = v_role)
      AND (branch       IS NULL OR branch       = v_branch)
      AND (year_of_study IS NULL OR year_of_study = v_year)
      AND (section      IS NULL OR UPPER(section) = UPPER(v_section))
      AND (school       IS NULL OR school       = v_school)
      AND (designation  IS NULL OR designation  = v_designation)
      AND (admin_title  IS NULL OR admin_title  = v_admin_title);
 
    RETURN IF(v_count > 0, 1, 0);
END$$
 
-- Function: Get attendance percentage for an event
CREATE FUNCTION fn_attendance_pct(p_event_id INT, p_session_id INT)
RETURNS DECIMAL(5,2)
DETERMINISTIC
READS SQL DATA
BEGIN
    DECLARE v_total INT DEFAULT 0;
    DECLARE v_present INT DEFAULT 0;
 
    SELECT COUNT(*) INTO v_total
    FROM responses WHERE event_id = p_event_id;
 
    SELECT COUNT(*) INTO v_present
    FROM attendance_records
    WHERE session_id = p_session_id AND status = 'present';
 
    IF v_total = 0 THEN RETURN 0.00; END IF;
    RETURN ROUND((v_present / v_total) * 100, 2);
END$$
 
-- Function: Get average feedback rating for an event
CREATE FUNCTION fn_avg_feedback(p_event_id INT)
RETURNS DECIMAL(3,2)
DETERMINISTIC
READS SQL DATA
BEGIN
    DECLARE v_avg DECIMAL(3,2) DEFAULT 0.00;
    SELECT COALESCE(AVG(overall_rating), 0) INTO v_avg
    FROM feedback_responses
    WHERE event_id = p_event_id AND overall_rating IS NOT NULL;
    RETURN v_avg;
END$$
 
 
-- ================================================================
--  STORED PROCEDURES
-- ================================================================
 
-- Procedure: Initialise attendance for a session
-- Marks all registered participants as 'absent' (default)
CREATE PROCEDURE sp_init_attendance(
    IN  p_session_id INT,
    IN  p_event_id   INT,
    OUT p_count      INT
)
BEGIN
    DECLARE done INT DEFAULT 0;
    DECLARE v_user_id INT;
 
    -- Cursor over all registered participants
    DECLARE cur_participants CURSOR FOR
        SELECT user_id FROM responses
        WHERE event_id = p_event_id AND user_id IS NOT NULL;
 
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET done = 1;
 
    SET p_count = 0;
 
    OPEN cur_participants;
    read_loop: LOOP
        FETCH cur_participants INTO v_user_id;
        IF done THEN LEAVE read_loop; END IF;
 
        -- Insert only if not already exists
        INSERT IGNORE INTO attendance_records
            (session_id, event_id, user_id, status, marked_via)
        VALUES
            (p_session_id, p_event_id, v_user_id, 'absent', 'auto');
 
        SET p_count = p_count + 1;
    END LOOP;
    CLOSE cur_participants;
END$$
 
-- Procedure: Mark QR attendance (validates token, prevents replay)
CREATE PROCEDURE sp_mark_qr_attendance(
    IN  p_session_token VARCHAR(64),
    IN  p_user_id       INT,
    OUT p_result        VARCHAR(100)
)
proc_body: BEGIN
    DECLARE v_session_id   INT;
    DECLARE v_event_id     INT;
    DECLARE v_is_active    TINYINT;
    DECLARE v_expires      DATETIME;
    DECLARE v_already      INT DEFAULT 0;
 
    -- Get session details
    SELECT session_id, event_id, is_active, token_expires
    INTO v_session_id, v_event_id, v_is_active, v_expires
    FROM attendance_sessions
    WHERE session_token = p_session_token;
 
    IF v_session_id IS NULL THEN
        SET p_result = 'ERROR:Invalid QR code';
        LEAVE proc_body;
    END IF;
 
    IF v_is_active = 0 THEN
        SET p_result = 'ERROR:This attendance session is closed';
        LEAVE proc_body;
    END IF;
 
    IF NOW() > v_expires THEN
        SET p_result = 'ERROR:QR code has expired. Ask organizer for a new one';
        LEAVE proc_body;
    END IF;
 
    -- Check if already marked present
    SELECT COUNT(*) INTO v_already
    FROM attendance_records
    WHERE session_id = v_session_id AND user_id = p_user_id AND status = 'present';
 
    IF v_already > 0 THEN
        SET p_result = 'ALREADY:Attendance already recorded';
        LEAVE proc_body;
    END IF;
 
    -- Mark present (upsert)
    INSERT INTO attendance_records (session_id, event_id, user_id, status, marked_via, marked_at)
    VALUES (v_session_id, v_event_id, p_user_id, 'present', 'qr', NOW())
    ON DUPLICATE KEY UPDATE
        status     = 'present',
        marked_via = 'qr',
        marked_at  = NOW();
 
    -- Log
    INSERT INTO audit_log (event_id, user_id, action, detail)
    VALUES (v_event_id, p_user_id, 'QR_ATTENDANCE', CONCAT('Session:', v_session_id));
 
    SET p_result = CONCAT('OK:Attendance marked — Welcome!');
END$$
 
-- Procedure: Generate attendance report (uses cursor)
CREATE PROCEDURE sp_attendance_report(IN p_event_id INT)
BEGIN
    DECLARE done INT DEFAULT 0;
    DECLARE v_name       VARCHAR(100);
    DECLARE v_reg        VARCHAR(30);
    DECLARE v_branch     VARCHAR(50);
    DECLARE v_status     VARCHAR(10);
    DECLARE v_marked_at  DATETIME;
 
    DECLARE cur_report CURSOR FOR
        SELECT u.name, u.reg_number, u.branch,
               COALESCE(ar.status, 'absent') AS status,
               ar.marked_at
        FROM responses r
        JOIN users u ON u.user_id = r.user_id
        LEFT JOIN attendance_records ar ON ar.user_id = u.user_id
            AND ar.session_id = (
                SELECT ats2.session_id FROM attendance_sessions ats2
                WHERE ats2.event_id = p_event_id
                ORDER BY ats2.created_at DESC LIMIT 1
            )
        WHERE r.event_id = p_event_id
        ORDER BY u.name;
 
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET done = 1;
 
    -- Use a temp table (session-scoped, safe in stored proc)
    DROP TEMPORARY TABLE IF EXISTS tmp_att_report;
    CREATE TEMPORARY TABLE tmp_att_report (
        name       VARCHAR(100),
        reg_number VARCHAR(30),
        branch     VARCHAR(50),
        att_status VARCHAR(10),
        marked_at  DATETIME
    );
 
    OPEN cur_report;
    rep_loop: LOOP
        FETCH cur_report INTO v_name, v_reg, v_branch, v_status, v_marked_at;
        IF done THEN LEAVE rep_loop; END IF;
        INSERT INTO tmp_att_report VALUES (v_name, v_reg, v_branch, v_status, v_marked_at);
    END LOOP;
    CLOSE cur_report;
 
    SELECT * FROM tmp_att_report ORDER BY att_status, name;
    DROP TEMPORARY TABLE IF EXISTS tmp_att_report;
END$$
 
-- Procedure: Close event and auto-mark absent for missing attendees
CREATE PROCEDURE sp_close_event(
    IN  p_event_id  INT,
    IN  p_closed_by INT,
    OUT p_msg       VARCHAR(200)
)
BEGIN
    DECLARE v_session_id INT;
 
    -- Close all active attendance sessions
    UPDATE attendance_sessions
    SET is_active = 0, closed_at = NOW()
    WHERE event_id = p_event_id AND is_active = 1;
 
    -- Get most recent session
    SELECT session_id INTO v_session_id
    FROM attendance_sessions
    WHERE event_id = p_event_id
    ORDER BY created_at DESC LIMIT 1;
 
    IF v_session_id IS NOT NULL THEN
        -- Mark everyone not present as absent
        UPDATE attendance_records
        SET status = 'absent'
        WHERE session_id = v_session_id AND status != 'present';
    END IF;
 
    -- Mark event completed
    UPDATE events SET status = 'completed', is_closed = 1 WHERE event_id = p_event_id;
 
    -- Enable feedback and set 24-hour closing window
    -- feedback_closes_at = event start time + 24 hours
    UPDATE events
    SET feedback_open      = 1,
        feedback_closes_at = DATE_ADD(CONCAT(event_date, ' ', start_time), INTERVAL 24 HOUR)
    WHERE event_id = p_event_id AND feedback_enabled = 1;
 
    -- Log
    INSERT INTO audit_log (event_id, user_id, action)
    VALUES (p_event_id, p_closed_by, 'EVENT_CLOSED');
 
    SET p_msg = 'Event closed. Feedback enabled for attendees.';
END$$
 
 
-- ================================================================
--  TRIGGERS
-- ================================================================
 
-- Trigger: After event INSERT — auto-create a permanent manual attendance session
-- This ensures manual marking works immediately without the organizer starting a QR session
CREATE TRIGGER trg_event_insert_manual_session
AFTER INSERT ON events
FOR EACH ROW
BEGIN
    DECLARE v_token VARCHAR(64);
    SET v_token = CONCAT(HEX(NEW.event_id), '-manual-', HEX(UNIX_TIMESTAMP()));
    INSERT INTO attendance_sessions
        (event_id, session_name, session_token, token_expires, is_active, allow_walkin, created_by)
    VALUES
        (NEW.event_id, 'Manual Attendance', v_token,
         DATE_ADD(NOW(), INTERVAL 10 YEAR),  -- effectively never expires
         1, 0, NEW.created_by);
END$$
 
-- Trigger: After event INSERT — auto-create feedback questions
CREATE TRIGGER trg_event_insert_feedback
AFTER INSERT ON events
FOR EACH ROW
BEGIN
    IF NEW.feedback_enabled = 1 THEN
        INSERT INTO feedback_questions (event_id, question_text, question_type, sort_order, is_required)
        VALUES
        (NEW.event_id, 'Overall, how would you rate this event?',                 'rating', 1, 1),
        (NEW.event_id, 'How would you rate the content/material covered?',        'rating', 2, 1),
        (NEW.event_id, 'How would you rate the organization and logistics?',      'rating', 3, 1),
        (NEW.event_id, 'What did you like most about this event?',                'text',   4, 0),
        (NEW.event_id, 'What could be improved?',                                 'text',   5, 0),
        (NEW.event_id, 'Would you attend future events by this organizer?',       'mcq',    6, 1);
 
        -- Store MCQ options for feedback in feedback_options
        INSERT INTO feedback_options (fq_id, option_text, sort_order)
        SELECT fq_id, opt, so
        FROM feedback_questions
        CROSS JOIN (
            SELECT 'Yes, definitely' AS opt, 1 AS so UNION ALL
            SELECT 'Yes, probably',          2 UNION ALL
            SELECT 'Not sure',               3 UNION ALL
            SELECT 'Probably not',           4 UNION ALL
            SELECT 'No',                     5
        ) opts
        WHERE event_id = NEW.event_id
          AND question_text = 'Would you attend future events by this organizer?'
          AND question_type = 'mcq';
    END IF;
END$$
 
-- Trigger: After INSERT on responses — log registration
CREATE TRIGGER trg_response_insert_log
AFTER INSERT ON responses
FOR EACH ROW
BEGIN
    INSERT INTO audit_log (event_id, user_id, action, detail)
    VALUES (NEW.event_id, NEW.user_id, 'REGISTRATION',
            CONCAT('Response ID: ', NEW.response_id));
END$$
 
-- Trigger: After INSERT on attendance_records — log
CREATE TRIGGER trg_attendance_insert_log
AFTER INSERT ON attendance_records
FOR EACH ROW
BEGIN
    INSERT INTO audit_log (event_id, user_id, action, detail)
    VALUES (NEW.event_id, NEW.user_id, 'ATTENDANCE_MARKED',
            CONCAT('Status:', NEW.status, ' Via:', NEW.marked_via));
END$$
 
-- Trigger: After UPDATE on attendance_records — log change
CREATE TRIGGER trg_attendance_update_log
AFTER UPDATE ON attendance_records
FOR EACH ROW
BEGIN
    IF OLD.status != NEW.status THEN
        INSERT INTO audit_log (event_id, user_id, action, detail)
        VALUES (NEW.event_id, NEW.user_id, 'ATTENDANCE_UPDATED',
                CONCAT('From:', OLD.status, ' To:', NEW.status));
    END IF;
END$$
 
-- Trigger: Prevent duplicate QR scan (anti-sharing measure)
CREATE TRIGGER trg_walkin_before_insert
BEFORE INSERT ON walk_in_attendance
FOR EACH ROW
BEGIN
    DECLARE v_active TINYINT;
    DECLARE v_expired DATETIME;
 
    SELECT is_active, token_expires
    INTO v_active, v_expired
    FROM attendance_sessions WHERE session_id = NEW.session_id;
 
    IF v_active = 0 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Attendance session is closed';
    END IF;
 
    IF NOW() > v_expired THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'QR code has expired';
    END IF;
END$$
 
-- NOTE: feedback_open is set directly by sp_close_event (see above).
-- A self-referential AFTER UPDATE trigger on events cannot UPDATE events in MySQL,
-- so we handle this entirely in the stored procedure instead.
-- Dummy trigger placeholder kept for academic DDL coverage:
CREATE TRIGGER trg_event_complete_feedback
AFTER UPDATE ON events
FOR EACH ROW
BEGIN
    -- Log when event is completed (audit only — feedback set by sp_close_event)
    IF OLD.status != 'completed' AND NEW.status = 'completed' THEN
        INSERT INTO audit_log (event_id, user_id, action, detail)
        VALUES (NEW.event_id, NULL, 'EVENT_COMPLETED',
                CONCAT('Feedback enabled: ', NEW.feedback_enabled));
    END IF;
END$$
 
-- Trigger: Prevent over-registration
CREATE TRIGGER trg_prevent_overregistration
BEFORE INSERT ON responses
FOR EACH ROW
BEGIN
    DECLARE v_max INT;
    DECLARE v_cnt INT;
 
    SELECT max_registrations INTO v_max FROM events WHERE event_id = NEW.event_id;
 
    IF v_max IS NOT NULL THEN
        SELECT COUNT(*) INTO v_cnt FROM responses WHERE event_id = NEW.event_id;
        IF v_cnt >= v_max THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Registration limit reached for this event';
        END IF;
    END IF;
END$$
 
-- Trigger: After feedback submitted — update event avg (denormalised cache)
CREATE TRIGGER trg_feedback_after_insert
AFTER INSERT ON feedback_responses
FOR EACH ROW
BEGIN
    INSERT INTO audit_log (event_id, user_id, action)
    VALUES (NEW.event_id, NEW.user_id, 'FEEDBACK_SUBMITTED');
END$$
 
DELIMITER ;



-- ================================================================
--  INDEXES (for performance on complex queries)
-- ================================================================
CREATE INDEX idx_events_date        ON events(event_date);
CREATE INDEX idx_events_status      ON events(status);
CREATE INDEX idx_responses_event    ON responses(event_id);
CREATE INDEX idx_att_rec_session    ON attendance_records(session_id);
CREATE INDEX idx_att_rec_user       ON attendance_records(user_id);
CREATE INDEX idx_att_sess_event     ON attendance_sessions(event_id);
CREATE INDEX idx_walkin_session     ON walk_in_attendance(session_id);
CREATE INDEX idx_feedback_event     ON feedback_responses(event_id);
CREATE INDEX idx_audit_event        ON audit_log(event_id);
CREATE INDEX idx_users_role         ON users(role);
CREATE INDEX idx_users_role_type    ON users(role_type);
CREATE INDEX idx_elig_event         ON event_eligibility(event_id);