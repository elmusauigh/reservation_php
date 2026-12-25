# Roomly

Roomly permet de réserver une salle de réunion et de suivre une demande jusqu’à sa confirmation. Le propriétaire gère les salles, les justificatifs, les tarifs et les demandes depuis un tableau de bord. Cette version est prévue pour une démonstration locale et privée sous XAMPP.

## Installer le projet sous Windows

Utilisez Apache et MariaDB avec PHP 8.2, les extensions PDO MySQL, mbstring et fileinfo, ainsi qu’un navigateur récent avec JavaScript. Les horaires sont ceux de Casablanca.

1. Installez [XAMPP](https://www.apachefriends.org/) et démarrez **Apache** et **MySQL**.
2. Ouvrez PowerShell et clonez le dépôt dans un dossier libre.

   ```powershell
   Set-Location C:\xampp\htdocs
   git clone https://github.com/elmusauigh/reservation_php.git reserveee
   ```

3. Ouvrez [phpMyAdmin](http://localhost/phpmyadmin/). Pour une nouvelle installation, créez une base vide nommée `roomly` en `utf8mb4_general_ci`. Sélectionnez cette base et importez [BD_sql/base.sql](BD_sql/base.sql). Le script crée les tables et trois salles de démonstration.
4. Ouvrez [Roomly](http://localhost/reserveee/client.php) et créez un compte. Si vous avez choisi un autre nom de dossier, adaptez les liens locaux.

### Si vous avez déjà une base

Sauvegardez votre base avant toute migration. Réservez `base.sql` aux bases vides.

- Si votre installation utilise déjà les tables `salles`, `justificatifs` et `photos_salles` et qu’il manque les champs de facturation, importez [BD_sql/migration_tarifs.sql](BD_sql/migration_tarifs.sql) dans la base existante.
- Si votre ancienne version utilise uniquement `users`, `reservations` et le dossier `uploads/`, conservez cette base et ses fichiers. Installez cette version dans une base distincte. Le script des tarifs ne transfère ni les anciens comptes ni les pièces jointes.

### Donner accès au propriétaire

Dans [l’inscription](http://localhost/reserveee/inscription.php), créez un compte dédié. Dans l’onglet **SQL** de la base Roomly, remplacez l’adresse d’exemple par celle du compte concerné puis exécutez cette requête.

```sql
UPDATE users SET is_owner = 1 WHERE email = 'proprietaire@example.test';
```

Reconnectez-vous avec ce compte pour ouvrir [l’espace propriétaire](http://localhost/reserveee/owner.php). Utilisez un deuxième compte pour tester le parcours client.

## Tester une réservation

1. **Propriétaire** — Dans **Mes salles**, choisissez **Modifier**. Réglez la capacité, les équipements, la disponibilité et le tarif en MAD par tranche de 15 minutes. Vous pouvez aussi ajouter une salle ou changer sa photo.
2. **Client** — Filtrez les salles par date, nombre de places et équipement. Sélectionnez une salle, un jour disponible et deux horaires. **Tous** coche les équipements proposés par la salle. Le total estimé s’affiche avant l’envoi.
3. **Justificatif** — Pour la démonstration, utilisez un numéro fictif et un fichier de test au format PDF, JPG ou PNG de 5 Mo maximum. Évitez les véritables documents d’identité.
4. **Propriétaire** — Dans [Demandes de réservation reçues](http://localhost/reserveee/owner.php#demandes), cliquez sur **Voir le justificatif** sous le nom du client. L’aperçu s’ouvre dans la page. Cliquez sur une image pour l’agrandir ou utilisez les commandes du lecteur PDF du navigateur. **Fermer** revient à la demande. Le téléchargement reste facultatif.
5. **Décision** — Confirmez la réservation ou indiquez un motif de refus. Dans [Mes réservations](http://localhost/reserveee/client.php#compte), le client peut consulter le statut et le total, télécharger le PDF après confirmation, ou modifier et annuler une réservation à venir. Une modification renvoie la demande en attente.

## Tarifs et revenus

Une réservation de 09 h 15 à 10 h 30 représente cinq tranches de 15 minutes. À 12,35 MAD la tranche, le total est de **61,75 MAD**.

- Le tarif actuel sert à l’estimation. La confirmation enregistre le tarif de la facture. Un changement de tarif de la salle conserve les montants déjà facturés.
- Un tarif de zéro correspond à une salle gratuite. Si le tarif est vide, le client reçoit une confirmation sans montant. Le premier tarif saisi permet de facturer les réservations confirmées encore sans prix.
- Le tableau de bord additionne les montants des réservations confirmées sur toutes les dates et affiche la part de chaque salle. Il signale les confirmations sans tarif et les exclut du total. Roomly ne suit pas l’encaissement des paiements.

## Configuration et fichiers

| Fichier | Rôle |
| --- | --- |
| `client.php`, `reservation.js` | Catalogue, disponibilités, estimation et suivi |
| `owner.php`, `equipements.js` | Tableau de bord, gestion des salles et sélection des équipements partagée avec le client |
| `enregistrer_reservation.php` | Validation, contrôle des conflits et enregistrement |
| `justificatif.php`, `justificatif.js` | Contrôle de l’accès propriétaire et aperçu des pièces |
| `photo.php`, `confirmation.php` | Photos des salles, confirmations et factures PDF |
| `inscription.php`, `connexion.php`, `deconnexion.php` | Comptes et authentification |
| `commun.php`, `session.php` | Connexion PDO, fonctions partagées et sessions |
| `style.css`, `.htaccess`, `routeur.php` | Présentation, accès local Apache et routage du serveur PHP de développement |

La connexion dans `commun.php` utilise par défaut `localhost`, le port `3306`, la base `roomly` et le compte local XAMPP `root` sans mot de passe. Pour adapter votre environnement, définissez les variables `ROOMLY_DB_HOST`, `ROOMLY_DB_PORT`, `ROOMLY_DB_NAME`, `ROOMLY_DB_USER` et `ROOMLY_DB_PASSWORD` dans la configuration locale du serveur. Gardez les secrets hors du dépôt.

- **PDF** — Pour générer les factures, Roomly cherche TCPDF dans `C:\xampp\phpMyAdmin\vendor\tecnickcom\tcpdf\tcpdf.php`. Si votre installation diffère, indiquez le chemin complet de `tcpdf.php` dans `ROOMLY_TCPDF`. Pour consulter les justificatifs PDF dans la page, activez le lecteur PDF intégré du navigateur.
- **Fichiers** — Les photos et justificatifs sont stockés dans MariaDB. Le dossier historique `uploads/` ne reçoit plus de fichiers. Si PHP refuse un fichier de moins de 5 Mo, vérifiez `upload_max_filesize` et `post_max_size` dans `php.ini`, puis redémarrez Apache.
- **E-mails** — Pour activer les notifications de décision, configurez l’envoi de courrier de PHP et définissez une adresse d’expéditeur dans `ROOMLY_FROM`.
- **Accès local** — Conservez les fichiers `.htaccess` et autorisez leur lecture par Apache. Ne publiez pas les justificatifs, les sauvegardes de la base ou les fichiers de configuration privés.
