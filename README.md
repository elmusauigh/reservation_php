# Roomly — Application de réservation de salles (PHP / MySQL)

Application web de réservation de salles de réunion développée en **PHP**, **MySQL (PDO)**, **HTML5** et **CSS3** (sans framework ni JavaScript).

Dépôt GitHub : https://github.com/elmusauigh/reservation_php

---

## Fonctionnalités

- **Authentification utilisateur** :
  - Inscription avec validation des champs, vérification d'unicité de l'e-mail et hachage sécurisé du mot de passe (`password_hash`).
  - Connexion avec vérification (`password_verify`) et régénération de session (`session_regenerate_id`).
  - Déconnexion sécurisée.
- **Catalogue des salles** (`client.php`) :
  - **Salle Atlas** (8 personnes · Écran · Wi-Fi)
  - **Salle Horizon** (14 personnes · Vidéoprojecteur · Wi-Fi)
  - **Espace Créatif** (6 personnes · Tableau blanc · Wi-Fi)
- **Formulaire de réservation sécurisé** (`enregistrer_reservation.php`) :
  - Accessible uniquement aux utilisateurs connectés.
  - Horaires au format **24h** par tranches de 15 minutes.
  - Vérification côté serveur : capacité maximale par salle, date non passée, heure de fin postérieure à l'heure de début, longueur des champs, équipements autorisés.
  - **Détection des conflits de créneaux** avec verrou MySQL (`GET_LOCK` / `RELEASE_LOCK`) pour éviter les doubles réservations simultanées.
  - **Envoi de pièce jointe sécurisé** (`PDF`, `JPG`, `PNG`, max 5 Mo) avec vérification du type MIME réel (`finfo`) et renommage aléatoire dans `uploads/`.
  - **Affichage des erreurs sur la même page** (`client.php#reservation`) avec conservation des données saisies.

---

## Structure du projet

```text
reserv/
├── BD_sql/
│   ├── base.sql                  # Script de création des tables (users, reservations)
│   └── connexion.php             # Connexion PDO à la base MySQL
├── uploads/                      # Dossier de stockage des pièces jointes
├── client.php                    # Page principale (espaces + formulaire de réservation)
├── connexion.php                 # Page de connexion
├── inscription.php               # Page d'inscription
├── deconnexion.php               # Script de déconnexion
├── enregistrer_reservation.php   # Traitement et validation des réservations
├── style.css                     # Feuille de style
└── README.md
```

---

## Installation et lancement (XAMPP)

### 1. Prérequis
- [XAMPP](https://www.apachefriends.org/) (PHP 8+ et MySQL / MariaDB)

### 2. Cloner ou placer le projet
Placez le dossier du projet dans le répertoire `htdocs` de XAMPP :

```bash
cd C:\xampp\htdocs
git clone https://github.com/elmusauigh/reservation_php.git reserv
```

### 3. Démarrer Apache et MySQL
Ouvrez **XAMPP Control Panel** et démarrez les modules **Apache** et **MySQL**.

### 4. Créer la base de données
1. Ouvrez **phpMyAdmin** à l'adresse `http://localhost/phpmyadmin`.
2. Créez une base de données nommée **`roomly`** (interclassement `utf8mb4_general_ci`).
3. Sélectionnez la base `roomly`, allez dans l'onglet **Importer**, puis importez le fichier `BD_sql/base.sql`.

> [!NOTE]
> Les paramètres par défaut dans `BD_sql/connexion.php` sont :
> - Hôte : `localhost`
> - Base : `roomly`
> - Utilisateur : `root`
> - Mot de passe : `""` (vide)
>
> Modifiez `BD_sql/connexion.php` si votre configuration MySQL locale est différente.

### 5. Accéder à l'application
Ouvrez votre navigateur à l'adresse :
```text
http://localhost/reserv/client.php
```

---

## Guide de test rapide (pour l'évaluation)

1. **Créer un compte** :
   - Cliquez sur **Créer un compte** (`inscription.php`).
   - Saisissez un nom, une adresse e-mail valide et un mot de passe d'au moins 8 caractères.
2. **Se connecter** :
   - Connectez-vous sur `connexion.php` avec le compte créé.
   - Vous êtes redirigé vers `client.php` avec l'affichage de vos informations et du formulaire de réservation.
3. **Tester une réservation valide** :
   - Choisissez une salle (ex. `Salle Atlas`), un nombre de participants ≤ 8, une date future, un créneau (ex. `09:00` → `11:00`) et joignez un fichier PDF/JPG/PNG (≤ 5 Mo).
   - Soumettez : la page de confirmation s'affiche et la réservation est enregistrée dans la table `reservations` avec le statut `En attente`.
4. **Tester les validations d'erreurs (sur la même page)** :
   - **Capacité dépassée** : sélectionnez `Espace Créatif` (max 6) avec `10` participants → le message d'erreur s'affiche au-dessus du formulaire sans quitter la page et les champs restent remplis.
   - **Horaire invalide** : choisissez `14:00` en début et `10:00` en fin → erreur affichée sur la même page.
   - **Conflit de créneau** : tentez de réserver la même salle sur le même créneau horaire (ex. `09:30` → `10:30` sur `Salle Atlas` le même jour) → la demande est bloquée et un message d'indisponibilité s'affiche.
5. **Tester la déconnexion** :
   - Cliquez sur **Déconnexion** : le formulaire de réservation est masqué et l'accès direct à `enregistrer_reservation.php` redirige vers `connexion.php`.
