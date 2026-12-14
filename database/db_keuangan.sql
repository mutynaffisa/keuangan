-- Database praktikum keuangan; data fiktif. Jalankan pada database latihan.
CREATE DATABASE IF NOT EXISTS db_keuangan CHARACTER SET utf8mb4;
USE db_keuangan;
CREATE TABLE tagihan (
 id INT AUTO_INCREMENT PRIMARY KEY, nim VARCHAR(12) NOT NULL,
 periode VARCHAR(20) NOT NULL, total_tagihan INT UNSIGNED NOT NULL,
 UNIQUE(nim,periode)
);
CREATE TABLE pembayaran (
 id INT AUTO_INCREMENT PRIMARY KEY, tagihan_id INT NOT NULL,
 tanggal DATE NOT NULL, jumlah INT UNSIGNED NOT NULL,
 FOREIGN KEY(tagihan_id) REFERENCES tagihan(id)
);
INSERT INTO tagihan (id,nim,periode,total_tagihan) VALUES
(1,'2301001','2026-2027-GENAP',2500000),
(2,'2301002','2026-2027-GENAP',2500000),
(3,'2301003','2026-2027-GENAP',2500000),
(4,'2301004','2026-2027-GENAP',2500000);
INSERT INTO pembayaran (tagihan_id,tanggal,jumlah) VALUES
(1,'2027-01-10',1500000),(1,'2027-01-11',1000000),
(2,'2027-01-10',1500000),(4,'2027-01-10',2500000);
CREATE VIEW v_status_pembayaran AS
SELECT t.nim,t.periode,t.total_tagihan,
 COALESCE(SUM(p.jumlah),0) AS total_pembayaran,
 GREATEST(t.total_tagihan-COALESCE(SUM(p.jumlah),0),0) AS sisa_tagihan,
 CASE WHEN COALESCE(SUM(p.jumlah),0)>=t.total_tagihan
 THEN 'Lunas' ELSE 'Belum Lunas' END AS status_pembayaran
FROM tagihan t LEFT JOIN pembayaran p ON p.tagihan_id=t.id
GROUP BY t.id,t.nim,t.periode,t.total_tagihan;
