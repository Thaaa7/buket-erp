-- Data demo Buket ERP (PostgreSQL).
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
(3,'FLW-BABY','Baby''s Breath','filler','tangkai',2500,4000,45,10,1),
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

-- Sinkronkan nomor ID otomatis setelah insert dengan ID eksplisit.
SELECT setval(pg_get_serial_sequence('users','id'), COALESCE((SELECT MAX(id) FROM users),0)+1, false);
SELECT setval(pg_get_serial_sequence('customers','id'), COALESCE((SELECT MAX(id) FROM customers),0)+1, false);
SELECT setval(pg_get_serial_sequence('suppliers','id'), COALESCE((SELECT MAX(id) FROM suppliers),0)+1, false);
SELECT setval(pg_get_serial_sequence('materials','id'), COALESCE((SELECT MAX(id) FROM materials),0)+1, false);
SELECT setval(pg_get_serial_sequence('products','id'), COALESCE((SELECT MAX(id) FROM products),0)+1, false);
