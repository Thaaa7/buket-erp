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
