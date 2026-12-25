-- MariaDB / XAMPP : pour une base déjà installée, sans effacer les données.
ALTER TABLE salles
    ADD COLUMN IF NOT EXISTS tarif_15min DECIMAL(10,2) DEFAULT NULL;

ALTER TABLE reservations
    ADD COLUMN IF NOT EXISTS tarif_15min DECIMAL(10,2) DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS salle_facturee VARCHAR(100) DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS date_facture DATE DEFAULT NULL;
