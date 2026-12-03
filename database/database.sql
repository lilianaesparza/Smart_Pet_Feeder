
CREATE TABLE IF NOT EXISTS FeedingEvents (

    event_id INT AUTO_INCREMENT PRIMARY KEY,

    timestamp DATETIME DEFAULT CURRENT_TIMESTAMP,

    duration_s INT NOT NULL,

    ATE_g FLOAT NOT NULL,

    code INT NOT NULL,

    event_uuid VARCHAR(64) DEFAULT NULL,

    UNIQUE KEY unique_event_uuid (event_uuid)

);
