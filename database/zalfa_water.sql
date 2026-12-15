CREATE TABLE zalfa_settings (
  id INT PRIMARY KEY DEFAULT 1,
  stok_galon INT NOT NULL DEFAULT 25,
  harga_galon INT NOT NULL DEFAULT 5000,
  not_ready_count INT NOT NULL DEFAULT 0,
  is_open BOOLEAN NOT NULL DEFAULT TRUE
);

CREATE TABLE zalfa_orders (
  id SERIAL PRIMARY KEY,
  channel VARCHAR(50),
  nama VARCHAR(100) NOT NULL,
  waktu VARCHAR(30),
  alamat TEXT NOT NULL,
  jumlah INT NOT NULL,
  jarak NUMERIC(5,2) NOT NULL,
  layanan VARCHAR(50),
  total_bayar INT NOT NULL,
  payment_status VARCHAR(30) DEFAULT 'Belum Bayar',
  order_status VARCHAR(30) DEFAULT 'Menunggu',
  galon_kosong INT DEFAULT 0,
  completed_at TIMESTAMP
);

CREATE TABLE zalfa_customers (
  id SERIAL PRIMARY KEY,
  nama VARCHAR(100) NOT NULL,
  hp VARCHAR(30),
  alamat TEXT NOT NULL,
  jarak NUMERIC(5,2) NOT NULL,
  saldo_titipan INT NOT NULL DEFAULT 0
);

CREATE TABLE zalfa_titipan_logs (
  id SERIAL PRIMARY KEY,
  customer_id INT REFERENCES zalfa_customers(id) ON DELETE CASCADE,
  tipe VARCHAR(10) NOT NULL,
  qty INT NOT NULL,
  note TEXT,
  created_at TIMESTAMP DEFAULT NOW()
);
