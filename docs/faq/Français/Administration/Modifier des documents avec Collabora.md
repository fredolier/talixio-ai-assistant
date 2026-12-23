# Modifier Word, Excel et PowerPoint avec Collabora Online

Avec **Collabora Online**, les fichiers Word, Excel, PowerPoint et OpenDocument s'ouvrent sur un onglet **Modifier** du
lecteur de la bibliothèque, et **Nouveau** crée un document Word, un classeur Excel ou une présentation PowerPoint
vierge. Chaque enregistrement est une nouvelle version du fichier (l'ancienne reste dans ses versions), relue et indexée
à nouveau. Sans lui, ces fichiers gardent leur aperçu en lecture seule. Collabora demande environ **2 Go de mémoire**.

## Sur un serveur Docker (plusieurs personnes)
Page d'administration → **Services** → *Documents* → **Activer**. Ou en ligne de commande :
```bash
sudo deploy/docker/install-stack.sh --domain assistant.example.com --with-collabora
```
Collabora démarre avec la pile (l'image `collabora/code`, téléchargée la première fois) et est servi à
`https://assistant.example.com/collabora`. Chaque assistant reçoit son adresse tout seul : rien à régler. L'option est
gardée dans `deploy/docker/.env` ; indiquez-y `COLLABORA_IMAGE` pour fixer une version, `OFFICE_MEM` et `OFFICE_CPUS`
pour changer ses limites. Collabora lit et enregistre les fichiers à l'adresse des assistants, en passant par cette
machine. Comme il est sur ce serveur, ce n'est pas une requête sortante : les niveaux de confidentialité laissent tous
les espaces s'en servir.

## Sur un serveur simple (install.sh)
Lancez Collabora à côté de Talixio, joignable depuis cette machine seulement :
```bash
sudo docker run -d --name collabora --restart unless-stopped -p 127.0.0.1:9980:9980 \
  -e "aliasgroup1=https://assistant.example.com:443" \
  -e "extra_params=--o:ssl.enable=false --o:ssl.termination=true --o:net.service_root=/collabora" \
  collabora/code
```
Puis faites passer `/collabora` par le serveur web. Avec le Caddy installé par `install.sh --domain`, ajoutez dans le
bloc du site de `/etc/caddy/Caddyfile`, avant les autres lignes, puis `sudo systemctl reload caddy` :
```
handle /collabora/* {
    reverse_proxy 127.0.0.1:9980
}
```
(nginx : un `location /collabora/` avec `proxy_pass http://127.0.0.1:9980;`, `proxy_http_version 1.1;` et les en-têtes
`Upgrade` et `Connection "upgrade"` : l'éditeur utilise un WebSocket.)

Enfin, dans **Réglages → Documents** : **Adresse de Collabora Online** `https://assistant.example.com/collabora`, et
(dans les réglages avancés) **Adresse de Collabora vue depuis ce serveur** `http://127.0.0.1:9980/collabora`. Rechargez
la page : les fichiers bureautiques s'ouvrent désormais sur l'onglet Modifier.
En plein écran, l'éditeur prend tout l'écran, avec une fine barre en haut et **Quitter le plein écran** (Échap reste
dans l'éditeur).

## Un Collabora ailleurs
Vous pouvez donner l'adresse d'un Collabora de confiance sur un autre serveur. Il lit alors chaque fichier que vous
ouvrez : c'est une **requête sortante**, refusée dans un espace confidentiel ou secret (et pour un fichier du dossier
d'un tel espace, quel que soit l'espace d'où vous l'ouvrez), soumise au verrou Europe, et inscrite au journal des
requêtes sortantes. Son `aliasgroup1` doit autoriser l'adresse de votre assistant.

## Pas d'onglet Modifier ?
Quand Collabora est réglé mais ne répond pas, un fichier Word s'ouvre en lecture seule, et le lecteur le dit, avec
l'adresse interrogée et ce qui n'a pas marché. Talixio attend 4 secondes au plus, puis redemande au bout de 5 minutes
(ou dès que l'adresse change dans les Réglages). Sur la pile Docker, vérifiez :
```bash
cd deploy/docker && sudo docker compose ps collabora      # en marche, pas en train de redémarrer
sudo docker logs --tail 50 talixio-collabora              # une erreur au démarrage, ou arrêté faute de mémoire
sudo docker exec talixio-<nom> curl -sS -m 5 -o /dev/null -w '%{http_code}\n' http://talixio-caddy:9980/collabora/hosting/discovery
```
La dernière ligne, lancée depuis le conteneur d'un assistant, doit afficher `200`. Si Collabora redémarre en boucle,
donnez-lui plus de mémoire (`OFFICE_MEM=3g` dans `deploy/docker/.env`, puis relancez `install-stack.sh`).
Si son journal répète `Waiting for a new child`, Collabora ne peut pas lancer l'assistant qui ouvre les documents :
avant la 1.102.2, la pile l'en empêchait. Mettez Talixio à jour, puis relancez `install-stack.sh`.
Si l'éditeur reste sur « Connexion… » puis affiche « Hôte WOPI non autorisé », Collabora ne joint pas l'adresse de
l'assistant pour lire le fichier (`CheckFileInfo` … `Timeout` dans son journal). Depuis la 1.102.4 (1.102.5 derrière un autre proxy), il la joint
directement sur Caddy : mettez à jour, puis relancez `install-stack.sh`.

## Bon à savoir
- L'éditeur reçoit une clé pour un seul fichier, valable quatre heures, gardée sur le serveur seulement sous forme
  d'empreinte ; jamais votre mot de passe. Il ne peut que lire un fichier d'un dossier que vous ne pouvez pas modifier
  (l'onglet s'appelle alors **Document**).
- Un fichier n'est enregistré que sous le verrou de l'éditeur ; un fichier changé autrement depuis son ouverture dans
  l'éditeur n'est pas écrasé.
- L'éditeur affiche « Vous » comme auteur. Enregistrer sous un autre nom depuis l'éditeur n'est pas proposé.
- Après avoir changé l'adresse dans les Réglages, rechargez la page.
