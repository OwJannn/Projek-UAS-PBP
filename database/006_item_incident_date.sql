-- Migration 006: Tambah kolom tanggal & waktu kejadian (incident_date) pada tabel items
-- Membutuhkan: 002_items.sql

ALTER TABLE items
    ADD COLUMN incident_date DATETIME NULL DEFAULT NULL AFTER description;
