# Appzic Catuaba

Application web PHP/MySQL pour écouter plusieurs chansons avec leurs pistes instrumentales. La page publique est en lecture seule ; l’administration permet de gérer les chansons, les instruments, les pistes, les images et les textes du site.

## Fonctionnalités

- page publique avec sélection des chansons, images des instruments et lecture synchronisée ;
- mute, solo, volume et vumètres pour les utilisateurs ;
- page admin avec connexion par session PHP ;
- gestion des chansons, des instruments et de leurs images ;
- ajout de pistes via un menu déroulant des instruments ;
- téléversement et remplacement des fichiers audio ;
- réglages du nom de l’application, du titre principal et du slogan ;
- bibliothèque et réglages centralisés dans MySQL ;
- protection CSRF, requêtes SQL préparées et mots de passe hashés.

## Prérequis

- PHP 8.1 ou supérieur avec les extensions PDO MySQL et fileinfo ;
- MySQL ou MariaDB ;
- les dossiers `audio/` et `images/` accessibles en écriture par PHP.

## Installation sur une nouvelle base

1. Créez une base MySQL et un utilisateur dans cPanel.
2. Copiez `config.example.php` vers `config.php` et renseignez les accès à la base. Le fichier `config.php` est ignoré par Git et ne doit jamais être commité.
3. Importez `database.sql` dans la base avec phpMyAdmin ou le client MySQL.
4. Créez le premier administrateur depuis le terminal :

   ```bash
   php scripts/create_admin.php
   ```

   Le script demande l’identifiant et un mot de passe d’au moins 12 caractères.
5. Vérifiez que PHP peut écrire dans `audio/` et `images/`.
6. Servez le dossier avec PHP, par exemple :

   ```bash
   php -S localhost:8000
   ```

## Migration d’une installation existante

Sauvegardez la base, puis importez une seule fois :

```text
migrations/001_instruments_settings.sql
```

Cette migration ajoute les tables `instruments` et `settings`, ainsi que la colonne `tracks.instrument_id`. Ne l’exécutez pas sur une base fraîche créée avec `database.sql`, qui contient déjà ces éléments.

## Utilisation

- Le lecteur public se trouve sur `index.php`.
- Le lien **admin** en bas de page ouvre `admin/`.
- La première connexion utilise l’identifiant créé avec `scripts/create_admin.php`.
- Les chansons, instruments et réglages sont centralisés dans MySQL.
- Le menu d’ajout d’une piste utilise la liste des instruments.
- Le panneau **Debug upload** est replié en bas de l’administration ; ouvrez-le uniquement si nécessaire.

## Déploiement sur O2switch

La synchronisation Git déploie le code PHP et les fichiers statiques. Avant la mise en ligne :

1. sélectionnez PHP 8.1 ou supérieur dans cPanel ;
2. créez ou migrez la base MySQL ;
3. créez `config.php` sur l’hébergement avec les accès à la base, sans le committer ;
4. créez le premier administrateur si nécessaire ;
5. vérifiez les droits d’écriture des dossiers `audio/` et `images/`.

Si les fichiers dépassent les limites PHP, adaptez également `upload_max_filesize` et `post_max_size` dans la configuration PHP de cPanel.

## Structure

```text
index.php                Page publique paramétrable en lecture seule
app.js                   Lecteur audio public avec images des instruments
styles.css               Mise en forme publique
api/songs.php            API JSON publique
admin/                   Connexion et administration PHP
includes/                Configuration, base, bibliothèque et sessions
scripts/create_admin.php Création d’un administrateur
config.example.php       Exemple de configuration, sans secret
database.sql             Schéma MySQL pour une nouvelle installation
migrations/              Migrations pour une installation existante
audio/                   Fichiers audio téléversés
images/                  Images des instruments
```

## Sécurité

Ne commitez jamais `config.php`, un fichier `.env`, un mot de passe ou une clé privée. Les sessions utilisent des cookies HttpOnly et SameSite, les formulaires admin utilisent un jeton CSRF et les accès SQL utilisent des requêtes préparées.
