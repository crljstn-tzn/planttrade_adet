CREATE DATABASE IF NOT EXISTS `planttrade2`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `planttrade2`;

SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS `order_inclusion`;
DROP TABLE IF EXISTS `invoice`;
DROP TABLE IF EXISTS `cart_item`;
DROP TABLE IF EXISTS `cart`;
DROP TABLE IF EXISTS `plant_discount_season`;
DROP TABLE IF EXISTS `season`;
DROP TABLE IF EXISTS `inventory`;
DROP TABLE IF EXISTS `variety`;
DROP TABLE IF EXISTS `plant`;
DROP TABLE IF EXISTS `category`;
DROP TABLE IF EXISTS `size`;
DROP TABLE IF EXISTS `type`;
DROP TABLE IF EXISTS `user_phone_num`;
DROP TABLE IF EXISTS `order`;
DROP TABLE IF EXISTS `user`;

SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE `user` (
  `user_ID` INT NOT NULL AUTO_INCREMENT,
  `first_Name` VARCHAR(100) NULL,
  `last_Name` VARCHAR(100) NULL,
  `username` VARCHAR(100) NOT NULL,
  `email` VARCHAR(191) NOT NULL,
  `password` VARCHAR(255) NOT NULL,
  `role` VARCHAR(50) NOT NULL DEFAULT 'User',
  `street` VARCHAR(255) NULL,
  `barangay` VARCHAR(255) NULL,
  `city` VARCHAR(255) NULL,
  `province` VARCHAR(255) NULL,
  PRIMARY KEY (`user_ID`),
  UNIQUE KEY `uq_user_username` (`username`),
  UNIQUE KEY `uq_user_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `user_phone_num` (
  `user_Phone_ID` INT NOT NULL AUTO_INCREMENT,
  `user_ID` INT NOT NULL,
  `phone_number` VARCHAR(50) NOT NULL,
  `service_provider` VARCHAR(100) NULL,
  PRIMARY KEY (`user_Phone_ID`),
  KEY `idx_user_phone_user_id` (`user_ID`),
  CONSTRAINT `fk_user_phone_user`
    FOREIGN KEY (`user_ID`) REFERENCES `user` (`user_ID`)
    ON DELETE CASCADE
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `category` (
  `category_ID` INT NOT NULL AUTO_INCREMENT,
  `category_Name` VARCHAR(150) NOT NULL,
  `category_Description` TEXT NULL,
  `profit_Margin` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
  `overstock_Threshold` INT NULL DEFAULT 0,
  `is_Active` TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`category_ID`),
  UNIQUE KEY `uq_category_name` (`category_Name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `plant` (
  `plant_ID` INT NOT NULL AUTO_INCREMENT,
  `category_ID` INT NOT NULL,
  `plant_Name` VARCHAR(150) NOT NULL,
  `plant_Description` TEXT NULL,
  `sale_Season` ENUM('dry','rainy') NOT NULL DEFAULT 'dry',
  `is_Active` TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`plant_ID`),
  KEY `idx_plant_category_id` (`category_ID`),
  UNIQUE KEY `uq_plant_category_name` (`category_ID`, `plant_Name`),
  CONSTRAINT `fk_plant_category`
    FOREIGN KEY (`category_ID`) REFERENCES `category` (`category_ID`)
    ON DELETE RESTRICT
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `variety` (
  `variety_ID` INT NOT NULL AUTO_INCREMENT,
  `plant_ID` INT NOT NULL,
  `variety_Name` VARCHAR(150) NOT NULL,
  `variety_Description` TEXT NULL,
  `is_Active` TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`variety_ID`),
  KEY `idx_variety_plant_id` (`plant_ID`),
  UNIQUE KEY `uq_variety_plant_name` (`plant_ID`, `variety_Name`),
  CONSTRAINT `fk_variety_plant`
    FOREIGN KEY (`plant_ID`) REFERENCES `plant` (`plant_ID`)
    ON DELETE RESTRICT
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `type` (
  `type_ID` INT NOT NULL AUTO_INCREMENT,
  `type_Name` VARCHAR(100) NOT NULL,
  `type_Description` TEXT NULL,
  `best_For` VARCHAR(255) NULL,
  `maturity_time` INT NULL,
  PRIMARY KEY (`type_ID`),
  UNIQUE KEY `uq_type_name` (`type_Name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `size` (
  `size_ID` INT NOT NULL AUTO_INCREMENT,
  `size_Name` VARCHAR(100) NOT NULL,
  `size_In_Inches` DECIMAL(10,2) NULL,
  PRIMARY KEY (`size_ID`),
  UNIQUE KEY `uq_size_name` (`size_Name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `inventory` (
  `inventory_ID` INT NOT NULL AUTO_INCREMENT,
  `variety_ID` INT NOT NULL,
  `type_ID` INT NOT NULL,
  `size_ID` INT NOT NULL,
  `cost_Price` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `selling_Price` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `stock_Quantity` INT NOT NULL DEFAULT 0,
  `image_Path` VARCHAR(255) NULL,
  `is_Active` TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`inventory_ID`),
  KEY `idx_inventory_variety_id` (`variety_ID`),
  KEY `idx_inventory_type_id` (`type_ID`),
  KEY `idx_inventory_size_id` (`size_ID`),
  UNIQUE KEY `uq_inventory_variant` (`variety_ID`, `type_ID`, `size_ID`),
  CONSTRAINT `fk_inventory_variety`
    FOREIGN KEY (`variety_ID`) REFERENCES `variety` (`variety_ID`)
    ON DELETE RESTRICT
    ON UPDATE CASCADE,
  CONSTRAINT `fk_inventory_type`
    FOREIGN KEY (`type_ID`) REFERENCES `type` (`type_ID`)
    ON DELETE RESTRICT
    ON UPDATE CASCADE,
  CONSTRAINT `fk_inventory_size`
    FOREIGN KEY (`size_ID`) REFERENCES `size` (`size_ID`)
    ON DELETE RESTRICT
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `season` (
  `season_ID` INT NOT NULL AUTO_INCREMENT,
  `season_Name` VARCHAR(100) NOT NULL,
  `start_Date` DATE NOT NULL,
  `end_Date` DATE NOT NULL,
  `discount_Percentage` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
  PRIMARY KEY (`season_ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `plant_discount_season` (
  `plant_season_ID` INT NOT NULL,
  `plant_ID` INT NOT NULL,
  `season_ID` INT NOT NULL,
  PRIMARY KEY (`plant_season_ID`),
  KEY `idx_pds_plant_id` (`plant_ID`),
  KEY `idx_pds_season_id` (`season_ID`),
  UNIQUE KEY `uq_pds_plant_season` (`plant_ID`, `season_ID`),
  CONSTRAINT `fk_pds_plant`
    FOREIGN KEY (`plant_ID`) REFERENCES `plant` (`plant_ID`)
    ON DELETE CASCADE
    ON UPDATE CASCADE,
  CONSTRAINT `fk_pds_season`
    FOREIGN KEY (`season_ID`) REFERENCES `season` (`season_ID`)
    ON DELETE CASCADE
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `cart` (
  `cart_ID` INT NOT NULL AUTO_INCREMENT,
  `user_ID` INT NOT NULL,
  PRIMARY KEY (`cart_ID`),
  KEY `idx_cart_user_id` (`user_ID`),
  CONSTRAINT `fk_cart_user`
    FOREIGN KEY (`user_ID`) REFERENCES `user` (`user_ID`)
    ON DELETE CASCADE
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `cart_item` (
  `cart_Item_ID` INT NOT NULL,
  `cart_ID` INT NOT NULL,
  `inventory_ID` INT NOT NULL,
  `quantity` INT NOT NULL DEFAULT 1,
  PRIMARY KEY (`cart_Item_ID`),
  KEY `idx_cart_item_cart_id` (`cart_ID`),
  KEY `idx_cart_item_inventory_id` (`inventory_ID`),
  CONSTRAINT `fk_cart_item_cart`
    FOREIGN KEY (`cart_ID`) REFERENCES `cart` (`cart_ID`)
    ON DELETE CASCADE
    ON UPDATE CASCADE,
  CONSTRAINT `fk_cart_item_inventory`
    FOREIGN KEY (`inventory_ID`) REFERENCES `inventory` (`inventory_ID`)
    ON DELETE RESTRICT
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `order` (
  `order_ID` INT NOT NULL AUTO_INCREMENT,
  `user_ID` INT NOT NULL,
  `date_Ordered` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `delivery_DateTime` DATETIME NULL,
  `delivery_Status` ENUM('pending', 'ready for pick-up', 'out for delivery', 'delivered', 'cancelled', 'confirmed') NULL DEFAULT 'pending',
  `is_Active` TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`order_ID`),
  KEY `idx_order_user_id` (`user_ID`),
  CONSTRAINT `fk_order_user`
    FOREIGN KEY (`user_ID`) REFERENCES `user` (`user_ID`)
    ON DELETE RESTRICT
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `invoice` (
  `invoice_ID` INT NOT NULL AUTO_INCREMENT,
  `order_ID` INT NOT NULL,
  `date_Issued` DATETIME NULL,
  `total_Amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `payment_Method` VARCHAR(20) NOT NULL DEFAULT 'COD',
  `payment_DateTime` DATETIME NULL,
  PRIMARY KEY (`invoice_ID`),
  UNIQUE KEY `uq_invoice_order_id` (`order_ID`),
  CONSTRAINT `fk_invoice_order`
    FOREIGN KEY (`order_ID`) REFERENCES `order` (`order_ID`)
    ON DELETE CASCADE
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `order_inclusion` (
  `order_Inclusion_ID` INT NOT NULL,
  `order_ID` INT NOT NULL,
  `inventory_ID` INT NOT NULL,
  `quantity` INT NOT NULL DEFAULT 1,
  `subtotal` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `unit_Price_At_Sale` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `cost_Price_At_Sale` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  PRIMARY KEY (`order_Inclusion_ID`),
  KEY `idx_order_inclusion_order_id` (`order_ID`),
  KEY `idx_order_inclusion_inventory_id` (`inventory_ID`),
  CONSTRAINT `fk_order_inclusion_order`
    FOREIGN KEY (`order_ID`) REFERENCES `order` (`order_ID`)
    ON DELETE CASCADE
    ON UPDATE CASCADE,
  CONSTRAINT `fk_order_inclusion_inventory`
    FOREIGN KEY (`inventory_ID`) REFERENCES `inventory` (`inventory_ID`)
    ON DELETE RESTRICT
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
