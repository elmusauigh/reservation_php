-- Installation dans une base vide. Les trois salles fournies sont ajoutées plus bas.
SET NAMES utf8mb4;

-- 1. Un compte a le rôle client (0) ou propriétaire (1).
CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nom VARCHAR(100) NOT NULL,
    email VARCHAR(150) NOT NULL UNIQUE,
    mot_de_passe VARCHAR(255) NOT NULL,
    date_creation TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    is_owner TINYINT(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 2. Plusieurs demandes peuvent appartenir au même compte.
CREATE TABLE reservations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    nom VARCHAR(100) NOT NULL,
    email VARCHAR(150) NOT NULL,
    objet VARCHAR(255) NOT NULL,
    salle VARCHAR(100) NOT NULL,
    tarif_15min DECIMAL(10,2) DEFAULT NULL,
    salle_facturee VARCHAR(100) DEFAULT NULL,
    date_facture DATE DEFAULT NULL,
    participants INT NOT NULL,
    date_reservation DATE NOT NULL,
    heure_debut TIME NOT NULL,
    heure_fin TIME NOT NULL,
    equipements TEXT,
    informations TEXT,
    statut VARCHAR(30) DEFAULT 'En attente',
    date_creation TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    telephone VARCHAR(25) NULL,
    motif_refus VARCHAR(300) NULL,
    date_modification DATETIME(6) DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),

    CONSTRAINT fk_reservations_user FOREIGN KEY (user_id) REFERENCES users(id),
    INDEX plage (salle, date_reservation, heure_debut, heure_fin),
    INDEX idx_date_statut_heure (date_reservation, statut, heure_debut)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 3. Le nom unique de la salle correspond au champ reservations.salle.
CREATE TABLE salles (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nom VARCHAR(100) NOT NULL UNIQUE,
    capacite INT UNSIGNED NOT NULL,
    tarif_15min DECIMAL(10,2) DEFAULT NULL,
    active TINYINT(1) NOT NULL DEFAULT 1,
    equipements VARCHAR(255) NOT NULL DEFAULT '',
    description TEXT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO salles (nom, capacite, equipements, description) VALUES
('Salle Atlas', 8, 'Écran · Wi-Fi', 'Une salle confortable pour les réunions d''équipe.'),
('Salle Horizon', 14, 'Vidéoprojecteur · Wi-Fi', 'Un espace spacieux pour les présentations.'),
('Espace Créatif', 6, 'Tableau blanc · Wi-Fi', 'Un cadre flexible pour les ateliers collaboratifs.');

-- 4. Une photo par salle et une pièce justificative par réservation.
CREATE TABLE photos_salles (
    salle_id INT PRIMARY KEY,
    mime VARCHAR(20) NOT NULL,
    contenu MEDIUMBLOB NOT NULL,
    FOREIGN KEY (salle_id) REFERENCES salles(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE justificatifs (
    reservation_id INT PRIMARY KEY,
    id_carte VARCHAR(50) NOT NULL,
    mime VARCHAR(30) NOT NULL,
    contenu MEDIUMBLOB NOT NULL,
    FOREIGN KEY (reservation_id) REFERENCES reservations(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 5. Les parties supplémentaires des fichiers sont lues par position croissante.
CREATE TABLE photos_salles_blocs (
    salle_id INT NOT NULL,
    position_bloc INT NOT NULL,
    contenu MEDIUMBLOB NOT NULL,
    PRIMARY KEY (salle_id, position_bloc),
    FOREIGN KEY (salle_id) REFERENCES photos_salles(salle_id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE justificatifs_blocs (
    reservation_id INT NOT NULL,
    position_bloc INT NOT NULL,
    contenu MEDIUMBLOB NOT NULL,
    PRIMARY KEY (reservation_id, position_bloc),
    FOREIGN KEY (reservation_id) REFERENCES justificatifs(reservation_id) ON DELETE CASCADE
) ENGINE=InnoDB;
