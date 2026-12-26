CREATE TABLE IF NOT EXISTS products (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    sku VARCHAR(64) NOT NULL UNIQUE,
    title VARCHAR(255) NOT NULL,
    qty_on_hand INT NOT NULL DEFAULT 0,
    qty_reserved INT NOT NULL DEFAULT 0,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_sku (sku)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS order_allocations (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    marketplace VARCHAR(32) NOT NULL,
    external_order_id VARCHAR(100) NOT NULL,
    product_id INT UNSIGNED NOT NULL,
    qty INT NOT NULL,
    status ENUM('ALLOCATED', 'CANCELLED') NOT NULL DEFAULT 'ALLOCATED',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_marketplace_order_sku (marketplace, external_order_id, product_id),
    CONSTRAINT fk_alloc_product FOREIGN KEY (product_id) REFERENCES products(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS inventory_sync_queue (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    product_id INT UNSIGNED NOT NULL,
    target_channel VARCHAR(32) NOT NULL,
    available_qty INT NOT NULL,
    status ENUM('PENDING', 'PROCESSING', 'SYNCED', 'FAILED') NOT NULL DEFAULT 'PENDING',
    attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
    next_attempt_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_error TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_queue_poll (status, next_attempt_at),
    CONSTRAINT fk_queue_product FOREIGN KEY (product_id) REFERENCES products(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO products (sku, title, qty_on_hand, qty_reserved) VALUES
('CISCO-C9300-48P', 'Cisco Catalyst 9300 48-Port PoE+ Switch', 12, 0),
('MERAKI-MR46-HW', 'Cisco Meraki MR46 Wi-Fi 6 Access Point', 5, 0);
