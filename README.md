# Appzic Catuaba

Application web statique pour écouter plusieurs chansons avec leurs pistes instrumentales. Chaque piste peut être coupée avec **Mute**, isolée avec **Solo** ou réglée en volume.

## Fonctionnalités

- plusieurs chansons dans une bibliothèque ;
- création, renommage et suppression de chansons ;
- pistes personnalisables avec nom et fichier audio ;
- lecture synchronisée en boucle avec l’API Web Audio ;
- mute, solo, volume et vumètres ;
- import local des fichiers audio ;
- conservation des chansons et réglages dans le navigateur ;
- configuration optionnelle des fichiers audio sur le serveur via `songs.json`.

## Lancer l’application en local

L’application ne nécessite ni installation ni build. Servez simplement le dossier avec un serveur web statique.

Par exemple, depuis la racine du projet :

```bash
python3 -m http.server 8000
```

Puis ouvrez `http://localhost:8000` dans un navigateur.

Il est préférable de passer par un serveur local plutôt que d’ouvrir `index.html` directement, car le navigateur peut bloquer la lecture de `songs.json` en mode `file://`.

## Ajouter plusieurs chansons

Le fichier `songs.json` contient la bibliothèque servie par le site. Vous pouvez y ajouter autant de chansons que nécessaire.

```json
{
  "songs": [
    {
      "id": "mon-morceau",
      "title": "Mon morceau",
      "tracks": [
        {
          "id": "batterie",
          "name": "Batterie",
          "src": "audio/mon-morceau/batterie.mp3",
          "muted": false,
          "solo": false,
          "volume": 1
        },
        {
          "id": "basse",
          "name": "Basse",
          "src": "audio/mon-morceau/basse.mp3",
          "muted": false,
          "solo": false,
          "volume": 0.8
        }
      ]
    }
  ]
}
```

- `id` doit être unique pour chaque chanson et chaque piste.
- `src` est le chemin du fichier audio relatif à `index.html`.
- `volume` est compris entre `0` et `1`.
- `muted` et `solo` sont facultatifs.
- Laissez `src` vide si vous souhaitez importer l’audio depuis l’interface.

Les imports effectués depuis l’interface sont stockés dans IndexedDB et les réglages dans localStorage. Ils restent propres à chaque navigateur.

## Déployer sur O2switch

Cette version est destinée à un hébergement de fichiers statiques. Elle ne nécessite pas Node.js sur le serveur.

1. Vérifiez dans cPanel le dossier web de votre domaine ; sur un hébergement O2switch, il s’agit souvent de `public_html`, mais le nom peut varier.
2. Envoyez via FTP ou le gestionnaire de fichiers cPanel les fichiers `index.html`, `styles.css`, `app.js` et `songs.json`.
3. Envoyez également le dossier `audio/` si vous utilisez des fichiers audio sur le serveur.
4. Vérifiez que les chemins de `songs.json` correspondent aux fichiers réellement présents sur l’hébergement.
5. Ouvrez l’adresse de votre site et testez la lecture.

Ne commitez et ne déployez jamais de fichiers `.env`, de mots de passe ou d’identifiants FTP.

Pour une synchronisation automatique depuis GitHub, il faudra définir l’hôte FTP, le dossier distant et stocker les identifiants dans les secrets GitHub. Ces informations ne sont pas incluses dans ce dépôt.

## Structure

```text
index.html      Interface de l’application
styles.css      Mise en forme
app.js          Lecture audio et gestion de la bibliothèque
songs.json      Chansons et chemins des fichiers audio
audio/          Fichiers audio optionnels sur le serveur
```
