-- Support: one unified inbox for the tickets of every connected platform.
-- A platform (a project) sends tickets with its API key (connectors with the
-- "support" scope); people answer from /suport. See docs/suport.md.

-- support_tickets: one per request, owned by a project. The requester is a
-- person of the platform (no account here): email, name, the platform's own
-- user id and language. `context` is what the platform sends with the ticket
-- (plan, app version, page…).
CREATE TABLE IF NOT EXISTS support_tickets (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    uuid CHAR(36) NOT NULL,
    project_id INT UNSIGNED NOT NULL,
    connector_id INT UNSIGNED NULL,
    source VARCHAR(10) NOT NULL DEFAULT 'api',
    external_user_id VARCHAR(120) NULL,
    requester_email VARCHAR(190) NOT NULL,
    requester_name VARCHAR(150) NOT NULL DEFAULT '',
    language VARCHAR(5) NOT NULL DEFAULT 'ca',
    subject VARCHAR(190) NOT NULL,
    category VARCHAR(40) NOT NULL DEFAULT '',
    priority VARCHAR(10) NOT NULL DEFAULT 'normal',
    status VARCHAR(12) NOT NULL DEFAULT 'open',
    context MEDIUMTEXT NULL,
    assigned_user_id INT UNSIGNED NULL,
    last_reply_by VARCHAR(10) NOT NULL DEFAULT 'requester',
    last_reply_at DATETIME NOT NULL,
    requester_read_at DATETIME NULL,
    agent_read_at DATETIME NULL,
    closed_at DATETIME NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY support_tickets_uuid (uuid),
    KEY support_tickets_inbox (status, last_reply_at),
    KEY support_tickets_project (project_id, status, last_reply_at),
    KEY support_tickets_requester (project_id, requester_email),
    KEY support_tickets_external (project_id, external_user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- support_messages: the conversation. author: requester | agent | system.
-- internal = note of the team, never shown to the requester nor the platform.
CREATE TABLE IF NOT EXISTS support_messages (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ticket_id INT UNSIGNED NOT NULL,
    author VARCHAR(10) NOT NULL,
    user_id INT UNSIGNED NULL,
    author_name VARCHAR(150) NOT NULL DEFAULT '',
    body MEDIUMTEXT NOT NULL,
    internal TINYINT(1) NOT NULL DEFAULT 0,
    via VARCHAR(10) NOT NULL DEFAULT 'api',
    created_at DATETIME NOT NULL,
    KEY support_messages_ticket (ticket_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- support_attachments: files of a message, stored in storage/support/<ticket uuid>/.
CREATE TABLE IF NOT EXISTS support_attachments (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    uuid CHAR(36) NOT NULL,
    ticket_id INT UNSIGNED NOT NULL,
    message_id INT UNSIGNED NOT NULL,
    name VARCHAR(190) NOT NULL,
    mime VARCHAR(100) NOT NULL,
    bytes INT UNSIGNED NOT NULL,
    file_key VARCHAR(80) NOT NULL,
    created_at DATETIME NOT NULL,
    UNIQUE KEY support_attachments_uuid (uuid),
    KEY support_attachments_message (message_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- support_projects: the support settings of a project (categories, sender of
-- the replies, who is told about new tickets…), as JSON.
CREATE TABLE IF NOT EXISTS support_projects (
    project_id INT UNSIGNED NOT NULL PRIMARY KEY,
    settings MEDIUMTEXT NULL,
    updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- support_outbox: events for the platforms' webhooks (agent replied, status
-- changed), sent by the cron with retries.
CREATE TABLE IF NOT EXISTS support_outbox (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    connector_id INT UNSIGNED NOT NULL,
    ticket_id INT UNSIGNED NOT NULL,
    event VARCHAR(40) NOT NULL,
    payload MEDIUMTEXT NOT NULL,
    attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
    next_at DATETIME NOT NULL,
    sent_at DATETIME NULL,
    last_error VARCHAR(500) NULL,
    created_at DATETIME NOT NULL,
    KEY support_outbox_due (sent_at, next_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- API keys say what they may do: "contacts" (Mailing, the default of existing
-- keys) and/or "support". A support connection can also have a webhook and the
-- address of the ticket page in the platform.
SET @c := (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'connectors' AND column_name = 'scopes');
SET @s := IF(@c = 0, 'ALTER TABLE connectors ADD COLUMN scopes VARCHAR(60) NOT NULL DEFAULT ''contacts''', 'DO 0');
PREPARE st FROM @s;
EXECUTE st;
DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'connectors' AND column_name = 'webhook_url');
SET @s := IF(@c = 0, 'ALTER TABLE connectors ADD COLUMN webhook_url VARCHAR(255) NULL', 'DO 0');
PREPARE st FROM @s;
EXECUTE st;
DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'connectors' AND column_name = 'webhook_secret');
SET @s := IF(@c = 0, 'ALTER TABLE connectors ADD COLUMN webhook_secret TEXT NULL', 'DO 0');
PREPARE st FROM @s;
EXECUTE st;
DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'connectors' AND column_name = 'ticket_url');
SET @s := IF(@c = 0, 'ALTER TABLE connectors ADD COLUMN ticket_url VARCHAR(255) NULL', 'DO 0');
PREPARE st FROM @s;
EXECUTE st;
DEALLOCATE PREPARE st;
