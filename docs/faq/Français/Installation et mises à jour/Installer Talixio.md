# Installer Talixio (une personne, un serveur)

Sur une VM Debian 12+ ou Ubuntu 24.04+ :
```bash
git clone https://github.com/fredolier/talixio-ai-assistant.git
cd talixio-ai-assistant
sudo ./install.sh
```
Le script installe PHP, crée l'utilisateur système `talixio`, copie l'app dans `/opt/talixio`, écrit
`/etc/talixio/talixio.env` (avec un mot de passe aléatoire) et démarre deux services :
`talixio-web` (l'app sur 127.0.0.1:8080) et `talixio-worker` (Telegram, routines, tâches de fond).
Il démarre en mode « écho » (sans modèle) pour vérifier l'installation.

## L'adresse en HTTPS
- `--domain assistant.example.com` installe Caddy sur la VM (DNS vers la VM, ports 80 et 443 ouverts).
- `--bind 10.0.0.5:8080` quand votre proxy est sur une autre machine ; dans son Caddyfile :
  `assistant.example.com { reverse_proxy 10.0.0.5:8080 }`. N'ouvrez le port 8080 qu'au proxy.

## Le serveur web (pour essayer, non testé)
L'app tourne sur le serveur intégré de PHP ; cela ne change pas sans votre demande. FrankenPHP sur une installation
simple n'a **pas encore été testé** sur une Debian vierge : essayez-le sur un serveur que vous pouvez redémarrer. Pour
l'essayer, installez vous-même le binaire statique de FrankenPHP 1.14.0 (l'installateur ne le télécharge jamais), en
vérifiant sa somme de contrôle :
```
curl -fL -o /tmp/frankenphp https://github.com/php/frankenphp/releases/download/v1.14.0/frankenphp-linux-x86_64
echo "b6cb8617a176387e6b7f1020a776de549e994373b0107b01ba26afad969eb309  /tmp/frankenphp" | sha256sum -c -
sudo install -m 755 /tmp/frankenphp /usr/local/bin/frankenphp
```
Sur un serveur ARM : `frankenphp-linux-aarch64`, somme de contrôle
`8b9c6be633f7ac5bb6d42cb60bba519d6c31b3ca33b3fb0d0118f2dd77500b3d`. Si `sha256sum` n'affiche pas `OK`, arrêtez-vous.
Ces deux sommes ont été calculées à partir d'un seul téléchargement de chaque fichier, à la rédaction de cette page.
Comparez-les aussi avec l'empreinte (digest) que GitHub affiche pour le fichier sur
https://github.com/php/frankenphp/releases/tag/v1.14.0 (sous *Assets*) : si elles diffèrent, arrêtez-vous et ne
l'installez pas.
Lancez ensuite `sudo ./install.sh --web-server frankenphp`. Avant de redémarrer quoi que ce soit, l'installateur
vérifie que le PHP du binaire peut faire tourner Talixio : compatible threads, assez récent, avec les extensions
nécessaires. Sinon, il dit ce qui manque et laisse le serveur tel quel. Pour revenir : `sudo ./install.sh --web-server
php`. Vos données sont les mêmes avec les deux.

## Ensuite
- Ouvrez l'app, connectez-vous avec le mot de passe de `talixio.env`, puis réglez tout dans **Réglages**.
- *Lancer les vérifications* teste les connexions et chaque niveau de modèle (comme `sudo talixio doctor`).
- Activez la **connexion en deux étapes** (Réglages).
- Mot de passe oublié : `sudo talixio password`. Téléphone perdu : `sudo talixio totp off`.

Les données sont dans `/var/lib/talixio`. Voir aussi *Modules optionnels* et *Choisir le modèle*.
