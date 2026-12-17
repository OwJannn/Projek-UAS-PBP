-- Migration 007: Tambah dukungan kirim media (foto) dan shareloc pada chat serah terima,
-- serta kirim media (foto) pada chat Customer Service.
-- Membutuhkan: 004_claim_messages.sql, 005_reports_and_support.sql

ALTER TABLE claim_messages
    ADD COLUMN IF NOT EXISTS attachment VARCHAR(255) NULL AFTER message,
    ADD COLUMN IF NOT EXISTS latitude DECIMAL(10, 7) NULL AFTER attachment,
    ADD COLUMN IF NOT EXISTS longitude DECIMAL(10, 7) NULL AFTER latitude,
    ADD COLUMN IF NOT EXISTS location_label VARCHAR(150) NULL AFTER longitude;

ALTER TABLE support_messages
    ADD COLUMN IF NOT EXISTS attachment VARCHAR(255) NULL AFTER message;
