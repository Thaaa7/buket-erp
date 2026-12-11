CREATE DATABASE IF NOT EXISTS buket_erp CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE buket_erp;
SET FOREIGN_KEY_CHECKS=0;
DROP TABLE IF EXISTS customer_interactions;
DROP TABLE IF EXISTS audit_logs;
DROP TABLE IF EXISTS cash_transactions;
DROP TABLE IF EXISTS expenses;
DROP TABLE IF EXISTS supplier_bill_payments;
DROP TABLE IF EXISTS supplier_bills;
DROP TABLE IF EXISTS inventory_movements;
DROP TABLE IF EXISTS stock_batches;
DROP TABLE IF EXISTS production_usages;
DROP TABLE IF EXISTS work_orders;
DROP TABLE IF EXISTS stock_reservations;
DROP TABLE IF EXISTS payments;
DROP TABLE IF EXISTS custom_order_components;
DROP TABLE IF EXISTS order_items;
DROP TABLE IF EXISTS orders;
DROP TABLE IF EXISTS purchase_order_items;
DROP TABLE IF EXISTS purchase_orders;
DROP TABLE IF EXISTS product_bom;
DROP TABLE IF EXISTS products;
DROP TABLE IF EXISTS service_fees;
DROP TABLE IF EXISTS customers;
DROP TABLE IF EXISTS suppliers;
DROP TABLE IF EXISTS materials;
DROP TABLE IF EXISTS users;
SET FOREIGN_KEY_CHECKS=1;

CREATE TABLE users (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  email VARCHAR(160) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('admin','sales','inventory','production','purchasing','finance') NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE customers (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(150) NOT NULL,
  phone VARCHAR(40) NULL,
  email VARCHAR(160) NULL,
  address TEXT NULL,
  notes TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE suppliers (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(150) NOT NULL,
  contact_person VARCHAR(120) NULL,
  phone VARCHAR(40) NULL,
  email VARCHAR(160) NULL,
  address TEXT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE materials (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  sku VARCHAR(50) NOT NULL UNIQUE,
  name VARCHAR(160) NOT NULL,
  category ENUM('flower','filler','foliage','wrapping','ribbon','card','basket','foam','accessory','other') NOT NULL DEFAULT 'other',
  unit VARCHAR(30) NOT NULL DEFAULT 'pcs',
  purchase_price DECIMAL(14,2) NOT NULL DEFAULT 0,
  sale_price DECIMAL(14,2) NOT NULL DEFAULT 0,
  physical_stock DECIMAL(14,3) NOT NULL DEFAULT 0,
  min_stock DECIMAL(14,3) NOT NULL DEFAULT 0,
  is_perishable TINYINT(1) NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE products (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  sku VARCHAR(50) NOT NULL UNIQUE,
  name VARCHAR(160) NOT NULL,
  description TEXT NULL,
  size ENUM('S','M','L','Vase') NOT NULL DEFAULT 'M',
  sale_price DECIMAL(14,2) NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE product_bom (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  product_id BIGINT UNSIGNED NOT NULL,
  material_id BIGINT UNSIGNED NOT NULL,
  quantity DECIMAL(14,3) NOT NULL,
  UNIQUE KEY uq_product_material (product_id, material_id),
  CONSTRAINT fk_bom_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
  CONSTRAINT fk_bom_material FOREIGN KEY (material_id) REFERENCES materials(id)
) ENGINE=InnoDB;

CREATE TABLE service_fees (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  size_key ENUM('S','M','L','Vase') NOT NULL UNIQUE,
  label VARCHAR(80) NOT NULL,
  fee DECIMAL(14,2) NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

CREATE TABLE orders (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_number VARCHAR(32) NOT NULL UNIQUE,
  customer_id BIGINT UNSIGNED NOT NULL,
  order_type ENUM('catalog','custom') NOT NULL,
  payment_method ENUM('dp','full') NOT NULL,
  payment_status ENUM('unpaid','pending_verification','dp','paid','refund_pending') NOT NULL DEFAULT 'unpaid',
  order_status ENUM('pending_payment','confirmed','waiting_production','in_production','rework','ready','delivered','cancelled','stock_issue') NOT NULL DEFAULT 'pending_payment',
  due_at DATETIME NULL,
  subtotal DECIMAL(14,2) NOT NULL DEFAULT 0,
  service_fee DECIMAL(14,2) NOT NULL DEFAULT 0,
  discount_amount DECIMAL(14,2) NOT NULL DEFAULT 0,
  total_amount DECIMAL(14,2) NOT NULL DEFAULT 0,
  notes TEXT NULL,
  reference_image VARCHAR(255) NULL,
  created_by BIGINT UNSIGNED NOT NULL,
  confirmed_at DATETIME NULL,
  completed_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_orders_status (order_status, payment_status),
  INDEX idx_orders_created (created_at),
  CONSTRAINT fk_order_customer FOREIGN KEY (customer_id) REFERENCES customers(id),
  CONSTRAINT fk_order_user FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE order_items (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id BIGINT UNSIGNED NOT NULL,
  product_id BIGINT UNSIGNED NULL,
  item_name VARCHAR(180) NOT NULL,
  quantity INT UNSIGNED NOT NULL DEFAULT 1,
  unit_price DECIMAL(14,2) NOT NULL DEFAULT 0,
  line_total DECIMAL(14,2) NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_order_item_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
  CONSTRAINT fk_order_item_product FOREIGN KEY (product_id) REFERENCES products(id)
) ENGINE=InnoDB;

CREATE TABLE custom_order_components (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_item_id BIGINT UNSIGNED NOT NULL,
  material_id BIGINT UNSIGNED NOT NULL,
  quantity DECIMAL(14,3) NOT NULL,
  unit_sale_price DECIMAL(14,2) NOT NULL,
  unit_cost_snapshot DECIMAL(14,2) NOT NULL DEFAULT 0,
  subtotal DECIMAL(14,2) NOT NULL,
  CONSTRAINT fk_custom_component_item FOREIGN KEY (order_item_id) REFERENCES order_items(id) ON DELETE CASCADE,
  CONSTRAINT fk_custom_component_material FOREIGN KEY (material_id) REFERENCES materials(id)
) ENGINE=InnoDB;

CREATE TABLE payments (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id BIGINT UNSIGNED NOT NULL,
  payment_type ENUM('dp','full','balance','refund') NOT NULL,
  amount DECIMAL(14,2) NOT NULL,
  method ENUM('cash','bank_transfer','qris_manual','other') NOT NULL DEFAULT 'bank_transfer',
  status ENUM('pending','verified','rejected') NOT NULL DEFAULT 'pending',
  transaction_reference VARCHAR(120) NULL,
  notes TEXT NULL,
  verified_by BIGINT UNSIGNED NULL,
  verified_at DATETIME NULL,
  created_by BIGINT UNSIGNED NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_payment_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
  CONSTRAINT fk_payment_verifier FOREIGN KEY (verified_by) REFERENCES users(id),
  CONSTRAINT fk_payment_creator FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE stock_reservations (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_item_id BIGINT UNSIGNED NOT NULL,
  material_id BIGINT UNSIGNED NOT NULL,
  quantity DECIMAL(14,3) NOT NULL,
  status ENUM('active','released','consumed') NOT NULL DEFAULT 'active',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_reservation_material_status (material_id, status),
  CONSTRAINT fk_reservation_item FOREIGN KEY (order_item_id) REFERENCES order_items(id) ON DELETE CASCADE,
  CONSTRAINT fk_reservation_material FOREIGN KEY (material_id) REFERENCES materials(id)
) ENGINE=InnoDB;

CREATE TABLE work_orders (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_item_id BIGINT UNSIGNED NOT NULL UNIQUE,
  status ENUM('waiting','assembling','rework','completed','cancelled') NOT NULL DEFAULT 'waiting',
  qc_status ENUM('pending','passed','failed') NOT NULL DEFAULT 'pending',
  production_notes TEXT NULL,
  started_by BIGINT UNSIGNED NULL,
  completed_by BIGINT UNSIGNED NULL,
  started_at DATETIME NULL,
  completed_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_work_order_item FOREIGN KEY (order_item_id) REFERENCES order_items(id) ON DELETE CASCADE,
  CONSTRAINT fk_work_order_started_by FOREIGN KEY (started_by) REFERENCES users(id),
  CONSTRAINT fk_work_order_completed_by FOREIGN KEY (completed_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE production_usages (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  work_order_id BIGINT UNSIGNED NOT NULL,
  material_id BIGINT UNSIGNED NOT NULL,
  planned_qty DECIMAL(14,3) NOT NULL DEFAULT 0,
  actual_qty DECIMAL(14,3) NOT NULL DEFAULT 0,
  wasted_qty DECIMAL(14,3) NOT NULL DEFAULT 0,
  unit_cost DECIMAL(14,2) NOT NULL DEFAULT 0,
  reason VARCHAR(255) NULL,
  created_by BIGINT UNSIGNED NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_usage_work_order FOREIGN KEY (work_order_id) REFERENCES work_orders(id) ON DELETE CASCADE,
  CONSTRAINT fk_usage_material FOREIGN KEY (material_id) REFERENCES materials(id),
  CONSTRAINT fk_usage_user FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE purchase_orders (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  po_number VARCHAR(32) NOT NULL UNIQUE,
  supplier_id BIGINT UNSIGNED NOT NULL,
  status ENUM('draft','ordered','received','cancelled') NOT NULL DEFAULT 'ordered',
  notes TEXT NULL,
  ordered_by BIGINT UNSIGNED NOT NULL,
  received_by BIGINT UNSIGNED NULL,
  ordered_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  received_at DATETIME NULL,
  CONSTRAINT fk_po_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers(id),
  CONSTRAINT fk_po_ordered_by FOREIGN KEY (ordered_by) REFERENCES users(id),
  CONSTRAINT fk_po_received_by FOREIGN KEY (received_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE purchase_order_items (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  purchase_order_id BIGINT UNSIGNED NOT NULL,
  material_id BIGINT UNSIGNED NOT NULL,
  quantity_ordered DECIMAL(14,3) NOT NULL,
  quantity_received DECIMAL(14,3) NOT NULL DEFAULT 0,
  unit_cost DECIMAL(14,2) NOT NULL,
  CONSTRAINT fk_po_item_order FOREIGN KEY (purchase_order_id) REFERENCES purchase_orders(id) ON DELETE CASCADE,
  CONSTRAINT fk_po_item_material FOREIGN KEY (material_id) REFERENCES materials(id)
) ENGINE=InnoDB;

CREATE TABLE supplier_bills (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  purchase_order_id BIGINT UNSIGNED NOT NULL UNIQUE,
  supplier_id BIGINT UNSIGNED NOT NULL,
  bill_number VARCHAR(60) NOT NULL UNIQUE,
  amount DECIMAL(14,2) NOT NULL,
  paid_amount DECIMAL(14,2) NOT NULL DEFAULT 0,
  status ENUM('unpaid','partially_paid','paid') NOT NULL DEFAULT 'unpaid',
  due_date DATE NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_bill_po FOREIGN KEY (purchase_order_id) REFERENCES purchase_orders(id),
  CONSTRAINT fk_bill_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers(id)
) ENGINE=InnoDB;

CREATE TABLE supplier_bill_payments (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  supplier_bill_id BIGINT UNSIGNED NOT NULL,
  amount DECIMAL(14,2) NOT NULL,
  method ENUM('cash','bank_transfer','qris_manual','other') NOT NULL DEFAULT 'bank_transfer',
  reference VARCHAR(120) NULL,
  paid_by BIGINT UNSIGNED NOT NULL,
  paid_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_bill_payment_bill FOREIGN KEY (supplier_bill_id) REFERENCES supplier_bills(id),
  CONSTRAINT fk_bill_payment_user FOREIGN KEY (paid_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE expenses (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  expense_date DATE NOT NULL,
  category VARCHAR(100) NOT NULL,
  description VARCHAR(255) NOT NULL,
  amount DECIMAL(14,2) NOT NULL,
  method ENUM('cash','bank_transfer','qris_manual','other') NOT NULL DEFAULT 'cash',
  recorded_by BIGINT UNSIGNED NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_expense_user FOREIGN KEY (recorded_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE stock_batches (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  material_id BIGINT UNSIGNED NOT NULL,
  purchase_order_item_id BIGINT UNSIGNED NULL,
  batch_code VARCHAR(60) NOT NULL,
  unit_cost DECIMAL(14,2) NOT NULL,
  initial_qty DECIMAL(14,3) NOT NULL,
  remaining_qty DECIMAL(14,3) NOT NULL,
  received_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_batch_fifo (material_id, received_at, id),
  CONSTRAINT fk_batch_material FOREIGN KEY (material_id) REFERENCES materials(id),
  CONSTRAINT fk_batch_po_item FOREIGN KEY (purchase_order_item_id) REFERENCES purchase_order_items(id)
) ENGINE=InnoDB;

CREATE TABLE inventory_movements (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  material_id BIGINT UNSIGNED NOT NULL,
  movement_type ENUM('opening','purchase_in','reservation','production_use','waste','adjustment_in','adjustment_out','reservation_release') NOT NULL,
  quantity DECIMAL(14,3) NOT NULL,
  unit_cost DECIMAL(14,2) NOT NULL DEFAULT 0,
  reference_type VARCHAR(40) NULL,
  reference_id BIGINT UNSIGNED NULL,
  note VARCHAR(255) NULL,
  created_by BIGINT UNSIGNED NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_movement_material_date (material_id, created_at),
  CONSTRAINT fk_movement_material FOREIGN KEY (material_id) REFERENCES materials(id),
  CONSTRAINT fk_movement_user FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE cash_transactions (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  transaction_date DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  direction ENUM('in','out') NOT NULL,
  category ENUM('sales_payment','supplier_payment','operational_expense','refund','other') NOT NULL,
  description VARCHAR(255) NOT NULL,
  amount DECIMAL(14,2) NOT NULL,
  reference_type VARCHAR(40) NULL,
  reference_id BIGINT UNSIGNED NULL,
  recorded_by BIGINT UNSIGNED NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_cash_date (transaction_date, direction),
  CONSTRAINT fk_cash_user FOREIGN KEY (recorded_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE audit_logs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NULL,
  action VARCHAR(100) NOT NULL,
  entity_type VARCHAR(80) NULL,
  entity_id BIGINT UNSIGNED NULL,
  details TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_audit_user FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB;

-- Modul CRM: catatan interaksi & follow-up pelanggan.
-- Aman dijalankan berulang dan tidak menghapus data yang sudah ada.
CREATE TABLE IF NOT EXISTS customer_interactions (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  customer_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  channel ENUM('whatsapp','telepon','email','kunjungan','lainnya') NOT NULL DEFAULT 'whatsapp',
  interaction_type ENUM('follow_up','feedback','komplain','promosi','lainnya') NOT NULL DEFAULT 'follow_up',
  note TEXT NOT NULL,
  follow_up_date DATE NULL,
  status ENUM('open','done') NOT NULL DEFAULT 'open',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_interaction_followup (status, follow_up_date),
  CONSTRAINT fk_interaction_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
  CONSTRAINT fk_interaction_user FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB;

USE buket_erp;
INSERT INTO users (id,name,email,password_hash,role) VALUES
(1,'Owner Administrator','admin@buket.local','$2y$12$zmK.nKvFOupH.K1fSvnN6ObD/0hnkAag4H7q788w8MG0pA1N0uE6K','admin'),
(2,'Kasir Sales','sales@buket.local','$2y$12$.Z9gKKuafyIYpa3CB30yCOrXyi8GWIMCAuyaHMriQejBNTM4BqSHq','sales'),
(3,'Staf Gudang','inventory@buket.local','$2y$12$dvqkOJKD4QBl3pJR5TXac.nCHX9yCuHD8.bZu2pzFVf4n.1p99H4S','inventory'),
(4,'Florist Produksi','production@buket.local','$2y$12$sjx.o6/k9fsr2ItC02z69ON2tXYZ/jsHFkSzfSkVGIyOsYnjIzXO.','production'),
(5,'Staf Purchasing','purchasing@buket.local','$2y$12$4MQqn.Nwge0c0Vc8o9qiKec173jotJWk7vbCSir4mhnzQA3MS1CO6','purchasing'),
(6,'Staf Finance','finance@buket.local','$2y$12$CUnftTvryGdaXCz0nZwLgOspHKlJTvfdFV/lcsWv4WjsBvdCA2fKq','finance');

INSERT INTO customers (id,name,phone,email,address) VALUES
(1,'Pelanggan Umum','081234567890','pelanggan@example.com','Singaraja'),
(2,'Ayu Lestari','081298765432','ayu@example.com','Denpasar'),
(3,'Made Pradnya','082133344455',NULL,'Buleleng');
INSERT INTO suppliers (id,name,contact_person,phone,email,address) VALUES
(1,'Bali Fresh Flower','Ibu Rina','081111223344','supplier1@example.com','Denpasar'),
(2,'Packaging Dewata','Bapak Wayan','082222334455','supplier2@example.com','Singaraja');

INSERT INTO materials (id,sku,name,category,unit,purchase_price,sale_price,physical_stock,min_stock,is_perishable) VALUES
(1,'FLW-ROS-WHT','Mawar Putih','flower','tangkai',4500,7000,80,15,1),
(2,'FLW-ROS-RED','Mawar Merah','flower','tangkai',4500,7000,65,15,1),
(3,'FLW-BABY','Baby\'s Breath','filler','tangkai',2500,4000,45,10,1),
(4,'FOL-EUC','Daun Eucalyptus','foliage','tangkai',1800,3000,35,8,1),
(5,'WRP-KRAFT','Wrapping Kraft','wrapping','lembar',2500,4000,50,10,0),
(6,'WRP-SMOKE','Cellophane Smoke Grey','wrapping','lembar',3000,5000,30,8,0),
(7,'RIB-SATIN','Pita Satin','ribbon','meter',1000,2000,100,20,0),
(8,'CARD-GREET','Kartu Ucapan','card','buah',1500,3000,40,10,0),
(9,'ACC-BEAR','Boneka Mini','accessory','buah',12000,18000,12,3,0),
(10,'ACC-BALLOON','Balon','accessory','buah',5000,8000,20,5,0),
(11,'BASKET-S','Keranjang Mini','basket','buah',8000,12000,10,2,0),
(12,'FOAM-STD','Floral Foam','foam','blok',3000,5000,20,4,0),
(13,'ACC-CHOC','Cokelat Premium','accessory','buah',7000,10000,16,4,0);
INSERT INTO stock_batches (material_id,batch_code,unit_cost,initial_qty,remaining_qty,received_at) VALUES
(1,'OPEN-ROS-WHT',4500,80,80,NOW()),(2,'OPEN-ROS-RED',4500,65,65,NOW()),(3,'OPEN-BABY',2500,45,45,NOW()),
(4,'OPEN-EUC',1800,35,35,NOW()),(5,'OPEN-KRAFT',2500,50,50,NOW()),(6,'OPEN-SMOKE',3000,30,30,NOW()),
(7,'OPEN-SATIN',1000,100,100,NOW()),(8,'OPEN-CARD',1500,40,40,NOW()),(9,'OPEN-BEAR',12000,12,12,NOW()),
(10,'OPEN-BALLOON',5000,20,20,NOW()),(11,'OPEN-BASKET',8000,10,10,NOW()),(12,'OPEN-FOAM',3000,20,20,NOW()),(13,'OPEN-CHOC',7000,16,16,NOW());
INSERT INTO service_fees (size_key,label,fee) VALUES ('S','Buket Kecil / S',15000),('M','Buket Sedang / M',25000),('L','Buket Besar / L',40000),('Vase','Buket Meja / Vase',50000);
INSERT INTO products (id,sku,name,description,size,sale_price) VALUES
(1,'BKT-ROSE-S','Buket Mawar Putih S','Buket mawar putih minimalis dengan wrapping kraft.','S',65000),
(2,'BKT-ROSE-M','Buket Mawar Merah M','Buket mawar merah dengan filler dan pita satin.','M',105000),
(3,'BKT-MIX-M','Buket Mix Pastel M','Kombinasi bunga pastel untuk hadiah spesial.','M',125000);
INSERT INTO product_bom (product_id,material_id,quantity) VALUES
(1,1,5),(1,5,2),(1,7,1),(1,8,1),
(2,2,7),(2,3,3),(2,5,2),(2,7,1),(2,8,1),
(3,1,4),(3,3,4),(3,4,3),(3,6,2),(3,7,1),(3,8,1);
INSERT INTO inventory_movements (material_id,movement_type,quantity,unit_cost,reference_type,note,created_by) VALUES
(1,'opening',80,4500,'seed','Saldo awal demo',1),(2,'opening',65,4500,'seed','Saldo awal demo',1),(3,'opening',45,2500,'seed','Saldo awal demo',1),
(4,'opening',35,1800,'seed','Saldo awal demo',1),(5,'opening',50,2500,'seed','Saldo awal demo',1),(6,'opening',30,3000,'seed','Saldo awal demo',1),
(7,'opening',100,1000,'seed','Saldo awal demo',1),(8,'opening',40,1500,'seed','Saldo awal demo',1),(9,'opening',12,12000,'seed','Saldo awal demo',1),
(10,'opening',20,5000,'seed','Saldo awal demo',1),(11,'opening',10,8000,'seed','Saldo awal demo',1),(12,'opening',20,3000,'seed','Saldo awal demo',1),(13,'opening',16,7000,'seed','Saldo awal demo',1);
