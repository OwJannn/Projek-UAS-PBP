-- Migration 005: Tambah kolom titik koordinat peta (latitude & longitude) pada tabel items
-- Membutuhkan: 002_items.sql

ALTER TABLE items
    ADD COLUMN latitude DECIMAL(10, 8) NULL DEFAULT NULL AFTER location_id,
    ADD COLUMN longitude DECIMAL(11, 8) NULL DEFAULT NULL AFTER latitude;
