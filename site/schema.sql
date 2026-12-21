CREATE TABLE IF NOT EXISTS purr_duration_stats (
    duration_seconds INT UNSIGNED NOT NULL PRIMARY KEY,
    play_count BIGINT UNSIGNED NOT NULL DEFAULT 1,
    first_played_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_played_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT chk_stats_dur CHECK (duration_seconds BETWEEN 1 AND 86400),
    CONSTRAINT chk_stats_cnt CHECK (play_count >= 1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS purr_play_events (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    play_token CHAR(64) NOT NULL UNIQUE,
    action_type ENUM('play', 'download') NOT NULL DEFAULT 'play',
    hours_input INT UNSIGNED NOT NULL,
    minutes_input INT UNSIGNED NOT NULL,
    seconds_input INT UNSIGNED NOT NULL,
    total_seconds INT UNSIGNED NOT NULL,
    sound_mix VARCHAR(512) NOT NULL DEFAULT 'cat_purr:75',
    client_hash CHAR(64) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_action_type (action_type),
    INDEX idx_created_at (created_at),
    INDEX idx_total_seconds (total_seconds),
    CONSTRAINT chk_ev_h CHECK (hours_input BETWEEN 0 AND 24),
    CONSTRAINT chk_ev_m CHECK (minutes_input BETWEEN 0 AND 1440),
    CONSTRAINT chk_ev_s CHECK (seconds_input BETWEEN 0 AND 86400),
    CONSTRAINT chk_ev_tot CHECK (total_seconds BETWEEN 1 AND 86400)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS purr_mix_stats (
    mix_signature VARCHAR(255) NOT NULL PRIMARY KEY,
    play_count BIGINT UNSIGNED NOT NULL DEFAULT 0,
    download_count BIGINT UNSIGNED NOT NULL DEFAULT 0,
    last_used_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS purr_rate_limits (
    ip_hash CHAR(64) NOT NULL PRIMARY KEY,
    window_start INT UNSIGNED NOT NULL,
    request_count INT UNSIGNED NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
