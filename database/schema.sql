-- =====================================================================
--  CHTM Management Suite — full database setup
--  Creates three databases: portal (master login), hotel, POS.
--  Run with install.php, or import this file in phpMyAdmin / HeidiSQL.
--  WARNING: drops and recreates the three suite_* databases.
-- =====================================================================

-- ------------------------------------------------------------ PORTAL --
DROP DATABASE IF EXISTS suite_portal_db;
CREATE DATABASE suite_portal_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE suite_portal_db;

CREATE TABLE portal_users (
    id INT PRIMARY KEY AUTO_INCREMENT,
    username VARCHAR(50) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    full_name VARCHAR(100) NOT NULL,
    role ENUM('admin', 'user') NOT NULL DEFAULT 'user',
    last_login DATETIME NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- admin / admin123
INSERT INTO portal_users (username, password, full_name, role) VALUES
('admin', '$2y$10$XQwetLLCkfPOq6i0gURaceEpnROAUTXRgUvKj9U0PdbDs5ZbFs9ny', 'Portal Administrator', 'admin');

-- Theme settings per system (keys like theme.hotel.accent / theme.hotel.mode),
-- edited by each system's admin under Settings.
CREATE TABLE settings (
    setting_key VARCHAR(64) NOT NULL PRIMARY KEY,
    setting_value VARCHAR(255) NOT NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------- HOTEL --
DROP DATABASE IF EXISTS suite_hotel_db;
CREATE DATABASE suite_hotel_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE suite_hotel_db;

CREATE TABLE users (
    id INT PRIMARY KEY AUTO_INCREMENT,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(100) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    role ENUM('Admin', 'Staff', 'Customer') NOT NULL DEFAULT 'Customer',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE rooms (
    id INT PRIMARY KEY AUTO_INCREMENT,
    room_number VARCHAR(10) NOT NULL UNIQUE,
    room_type VARCHAR(50) NOT NULL,
    price DECIMAL(10,2) NOT NULL,
    capacity INT NOT NULL DEFAULT 2,
    status ENUM('Available', 'Maintenance') NOT NULL DEFAULT 'Available'
) ENGINE=InnoDB;

CREATE TABLE reservations (
    id INT PRIMARY KEY AUTO_INCREMENT,
    guest_id INT NOT NULL,
    room_id INT NOT NULL,
    check_in DATE NOT NULL,
    check_out DATE NOT NULL,
    guest_count INT NOT NULL DEFAULT 1,
    guest_name VARCHAR(100) NULL,
    contact_number VARCHAR(30) NULL,
    special_requests VARCHAR(255) NULL,
    total_price DECIMAL(10,2) NOT NULL DEFAULT 0,
    -- 'Pending' = room and dates are locked while the guest finishes details and payment.
    status ENUM('Pending', 'Confirmed', 'Checked-in', 'Checked-out', 'Cancelled') NOT NULL DEFAULT 'Pending',
    hold_expires_at DATETIME NULL,
    amount_paid DECIMAL(10,2) NULL,
    change_amount DECIMAL(10,2) NULL,
    paid_at DATETIME NULL,
    staff_id INT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (guest_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (room_id) REFERENCES rooms(id) ON DELETE CASCADE,
    FOREIGN KEY (staff_id) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_room_dates (room_id, check_in, check_out)
) ENGINE=InnoDB;

-- admin@test.com / admin123, staff@test.com / staff123, customer@test.com / customer123
INSERT INTO users (name, email, password, role) VALUES
('System Admin', 'admin@test.com', '$2y$10$XQwetLLCkfPOq6i0gURaceEpnROAUTXRgUvKj9U0PdbDs5ZbFs9ny', 'Admin'),
('Front Desk Staff', 'staff@test.com', '$2y$10$t59d3hx9r0E7U2sNp.F51e.Bo/x7SgnWgwS1PqTw1mPPelGfxFW5m', 'Staff'),
('Juan Dela Cruz', 'customer@test.com', '$2y$10$paJF10DqP8dKxO6MZOQzSeHBODjzwFJLgvdp2NvXOAgKetLlowruO', 'Customer');

INSERT INTO rooms (room_number, room_type, price, capacity) VALUES
('101', 'Standard', 1800.00, 2), ('102', 'Standard', 1800.00, 2),
('103', 'Deluxe', 2500.00, 3), ('104', 'Deluxe', 2500.00, 3),
('201', 'Family', 3800.00, 6), ('202', 'Suite', 4500.00, 4);

-- --------------------------------------------------------------- POS --
DROP DATABASE IF EXISTS suite_pos_db;
CREATE DATABASE suite_pos_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE suite_pos_db;

CREATE TABLE users (
    id INT PRIMARY KEY AUTO_INCREMENT,
    username VARCHAR(50) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,
    full_name VARCHAR(100),
    contact_details VARCHAR(20),
    role ENUM('admin', 'staff') NOT NULL
) ENGINE=InnoDB;

CREATE TABLE categories (
    id INT PRIMARY KEY AUTO_INCREMENT,
    name VARCHAR(100) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE products (
    id INT PRIMARY KEY AUTO_INCREMENT,
    category_id INT,
    name VARCHAR(100) NOT NULL,
    price DECIMAL(10,2) NOT NULL,
    stock INT NOT NULL,
    low_stock_threshold INT DEFAULT 5,
    status ENUM('active', 'archived') DEFAULT 'active',
    FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE transactions (
    id INT PRIMARY KEY AUTO_INCREMENT,
    staff_id INT,
    total_amount DECIMAL(10,2),
    tax_amount DECIMAL(10,2),
    payment_method VARCHAR(50),
    amount_paid DECIMAL(10,2),
    change_amount DECIMAL(10,2),
    status ENUM('completed', 'void') DEFAULT 'completed',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (staff_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE transaction_items (
    id INT PRIMARY KEY AUTO_INCREMENT,
    transaction_id INT,
    product_id INT,
    quantity INT,
    unit_price DECIMAL(10,2),
    subtotal DECIMAL(10,2),
    FOREIGN KEY (transaction_id) REFERENCES transactions(id),
    FOREIGN KEY (product_id) REFERENCES products(id)
) ENGINE=InnoDB;

CREATE TABLE activity_logs (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT,
    action VARCHAR(255),
    details TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE notifications (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT,
    message TEXT,
    is_read TINYINT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

INSERT INTO categories (name) VALUES ('Retail'), ('Food'), ('Drinks');

-- admin / admin123, staff / staff123
INSERT INTO users (username, password, full_name, contact_details, role) VALUES
('admin', '$2y$10$XQwetLLCkfPOq6i0gURaceEpnROAUTXRgUvKj9U0PdbDs5ZbFs9ny', 'POS Administrator', '09170000001', 'admin'),
('staff', '$2y$10$t59d3hx9r0E7U2sNp.F51e.Bo/x7SgnWgwS1PqTw1mPPelGfxFW5m', 'Cashier One', '09170000002', 'staff');

INSERT INTO products (category_id, name, price, stock, low_stock_threshold) VALUES
(2, 'Chicken Adobo Rice Meal', 120.00, 40, 5),
(2, 'Pancit Canton', 85.00, 30, 5),
(2, 'Ensaymada', 35.00, 4, 5),
(3, 'Iced Coffee', 75.00, 50, 10),
(3, 'Bottled Water', 20.00, 100, 10),
(3, 'Calamansi Juice', 45.00, 25, 5),
(1, 'CHTM Tumbler', 250.00, 12, 3),
(1, 'Souvenir Keychain', 60.00, 2, 3);
