# Appzic Catuaba

Application web PHP/MySQL pour écouter plusieurs chansons avec leurs pistes instrumentales. La page publique est en lecture seule ; l’administration permet de gérer les chansons, les pistes et les fichiers audio.

## Fonctionnalités

- page publique avec sélection des chansons et lecture synchronisée en boucle ;
- mute, solo, volume et vumètres pour les utilisateurs ;
- page admin avec connexion par session PHP ;
- création, renommage et suppression de chansons ;
- ajout, renommage et suppression de pistes ;
- téléversement et remplacement des fichiers audio ;
- bibliothèque centralisée dans MySQL ;
- protection CSRF, requêtes SQL préparées et mots de passe hashés.

## Prérequis

- PHP 8.1 ou supérieur avec les extensions PDO MySQL et fileinfo ;
- MySQL ou MariaDB ;
- un dossier `audio/` accessible en écriture par PHP.

## Installation

1. Créez une base MySQL et un utilisateur dans cPanel.
2. Copiez `config.example.php` vers `config.php` et renseignez les accès à la base. Le fichier `config.php` est ignoré par Git et ne doit jamais être commité.
3. Importez `database.sql` dans la base avec phpMyAdmin ou le client MySQL.
4. Créez le premier administrateur depuis le terminal :

   ```bash
   php scripts/create_admin.php
   ```

   Le script demande l’identifiant et un mot de passe d’au moins 12 caractères. Le mot de passe est hashé avant son enregistrement.
5. Vérifiez que PHP peut écrire dans `audio/`.
6. Servez le dossier avec PHP, par exemple :

   ```bash
   php -S localhost:8000
   ```

## Utilisation

- Le lecteur public se trouve sur `index.html`.
- Le lien **admin** en bas de page ouvre `admin/`.
- La première connexion utilise l’identifiant créé avec `scripts/create_admin.php`.
- Les chansons créées dans l’administration apparaissent automatiquement dans la page publique via `api/songs.php`.
- Après un téléversement audio, le panneau **Debug upload** affiche le SAPI PHP, l’UID/GID, le dossier audio, ses droits d’écriture, les informations du fichier reçu et l’erreur éventuelle. Il est visible uniquement dans l’administration et effacé après affichage.

## Déploiement sur O2switch

La synchronisation Git déploie le code PHP et les fichiers statiques. Avant la mise en ligne :

1. sélectionnez PHP 8.1 ou supérieur dans cPanel ;
2. créez la base et l’utilisateur MySQL ;
3. importez `database.sql` ;
4. créez `config.php` sur l’hébergement avec les accès à la base, sans le committer ;
5. créez le premier administrateur avec `scripts/create_admin.php` depuis le terminal ;
6. vérifiez les droits d’écriture du dossier `audio/`.

Si les fichiers audio dépassent les limites PHP, adaptez également `upload_max_filesize` et `post_max_size` dans la configuration PHP de cPanel.

## Structure

```text
index.html               Page publique en lecture seule
app.js                   Lecteur audio public
styles.css               Mise en forme publique
api/songs.php            API JSON publique
admin/                   Connexion et administration PHP
includes/                Configuration, base, bibliothèque et sessions
scripts/create_admin.php Création d’un administrateur
config.example.php       Exemple de configuration, sans secret
database.sql             Schéma MySQL
audio/                   Fichiers audio téléversés
```

## Sécurité

Ne commitez jamais `config.php`, un fichier `.env`, un mot de passe ou une clé privée. Les sessions utilisent des cookies HttpOnly et SameSite, les formulaires admin utilisent un jeton CSRF et les accès SQL utilisent des requêtes préparées.
