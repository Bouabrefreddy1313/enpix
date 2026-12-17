# Déploiement d'EnPix

Deux options :

| | **A. VPS** (recommandé) | **B. Hébergement mutualisé Hostinger** |
|---|---|---|
| Messagerie | Temps réel (Reverb) | Rafraîchissement toutes les 5 s (`CHAT_DRIVER=polling`) |
| « En train d'écrire… », ✓✓ instantanés | Oui | Non (✓✓ visibles au rafraîchissement suivant) |
| File d'attente (images WebP, posters vidéo, push) | Workers Supervisor | Cron chaque minute, ou `sync` |
| Posters des vidéos (ffmpeg) | Oui | Généralement non (ffmpeg absent) |
| PWA, notifications push, HTTPS | Oui | Oui (certificat SSL Hostinger) |

Fichiers fournis dans ce dossier :

- `nginx/immo-pwa.conf` : site nginx complet (HTTPS, PHP-FPM, fichiers pré-compressés, aucun script exécutable dans `/storage`)
- `nginx/pwa.conf` : en-têtes du service worker, du manifest et cache des assets (inclus par le précédent)
- `nginx/reverb-proxy.conf` : relais des websockets `wss://` vers Reverb (inclus par le précédent)
- `supervisor/immo-pwa.conf` : Reverb et 2 workers de file d'attente
- `hostinger/.htaccess-racine` : redirection vers `/public` si la racine web ne peut pas être changée

---

## A. VPS : Ubuntu 24.04, Nginx, PHP-FPM, MySQL, Supervisor

Exemple : domaine `immo.example.ci`, projet dans `/var/www/immo-pwa`, PHP 8.3. Adaptez ces valeurs dans les commandes et les fichiers de configuration.

### 1. Serveur

- [ ] Créer un utilisateur sudo, désactiver la connexion SSH root et par mot de passe (clé SSH uniquement)
- [ ] Pare-feu : `sudo ufw allow OpenSSH && sudo ufw allow 'Nginx Full' && sudo ufw enable`
- [ ] Paquets :

```bash
sudo apt update && sudo apt upgrade -y
sudo apt install -y nginx mysql-server supervisor git unzip ffmpeg \
  php8.3-fpm php8.3-cli php8.3-mysql php8.3-mbstring php8.3-xml php8.3-curl \
  php8.3-zip php8.3-gd php8.3-intl php8.3-bcmath php8.3-gmp
# Composer
curl -sS https://getcomposer.org/installer | php && sudo mv composer.phar /usr/local/bin/composer
# Node.js 20 LTS (build du front)
curl -fsSL https://deb.nodesource.com/setup_20.x | sudo -E bash - && sudo apt install -y nodejs
```

`php8.3-gmp` accélère le chiffrement des notifications push, et GD doit être compilé avec le support WebP (`php -r "var_dump(gd_info()['WebP Support']);"`).

- [ ] PHP (`/etc/php/8.3/fpm/php.ini` **et** `/etc/php/8.3/cli/php.ini`) :

```ini
upload_max_filesize = 110M
post_max_size = 120M
memory_limit = 512M
max_execution_time = 120
expose_php = Off
opcache.enable = 1
opcache.memory_consumption = 256
opcache.validate_timestamps = 0   ; vider avec "sudo systemctl reload php8.3-fpm" à chaque déploiement
```

### 2. Base de données

```bash
sudo mysql_secure_installation
sudo mysql -e "CREATE DATABASE immo_pwa CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'immo'@'localhost' IDENTIFIED BY 'MOT_DE_PASSE_FORT';
GRANT ALL PRIVILEGES ON immo_pwa.* TO 'immo'@'localhost'; FLUSH PRIVILEGES;"
```

### 3. Code et configuration

```bash
sudo mkdir -p /var/www/immo-pwa && sudo chown $USER:www-data /var/www/immo-pwa
git clone <dépôt> /var/www/immo-pwa && cd /var/www/immo-pwa
cp .env.example .env && nano .env
```

Dans `.env`, suivez les commentaires `PROD:`, en particulier :

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://immo.example.ci
LOG_LEVEL=warning
SESSION_SECURE_COOKIE=true
DB_USERNAME=immo
DB_PASSWORD=MOT_DE_PASSE_FORT
CHAT_DRIVER=reverb
BROADCAST_CONNECTION=reverb
REVERB_APP_ID=…  REVERB_APP_KEY=…  REVERB_APP_SECRET=…   # chaînes aléatoires : openssl rand -hex 16
REVERB_HOST=immo.example.ci
REVERB_PORT=443
REVERB_SCHEME=https
QUEUE_CONNECTION=database
DB_QUEUE_RETRY_AFTER=960
MAIL_MAILER=smtp …
IMMO_PHONE=…  IMMO_WHATSAPP=…
```

```bash
composer install --no-dev --optimize-autoloader
php artisan key:generate
php artisan webpush:vapid          # UNE seule fois (les régénérer invalide les abonnements push)
php artisan migrate --force
php artisan db:seed --force        # rôles, compte admin, réponses rapides, annonces de démonstration
php artisan storage:link
npm ci && npm run build            # front, service worker, manifest, fichiers .gz/.br
php artisan optimize               # cache de config, routes, vues et événements

sudo chown -R $USER:www-data storage bootstrap/cache
sudo chmod -R ug+rwX storage bootstrap/cache
```

- [ ] **Changer immédiatement le mot de passe de `admin@immo.ci`** (créé avec `password` par le seeder) : connexion → Réglages → Mot de passe.
- [ ] En production, `db:seed` ne crée pas les clients ni les conversations de démonstration. Il crée en revanche 20 annonces d'exemple, à supprimer dans l'admin si vous partez de zéro. Pour ne créer que l'essentiel : `php artisan db:seed --class=RoleSeeder --force && php artisan db:seed --class=AdminSeeder --force && php artisan db:seed --class=QuickReplySeeder --force`.

### 4. Nginx et HTTPS (Let's Encrypt)

HTTPS est **obligatoire** : sans lui, pas de service worker, d'installation de l'application, de notifications push ni de websockets sécurisés.

```bash
sudo cp deploy/nginx/immo-pwa.conf /etc/nginx/sites-available/immo-pwa
sudo nano /etc/nginx/sites-available/immo-pwa      # domaine, chemin, version de PHP
sudo ln -s /etc/nginx/sites-available/immo-pwa /etc/nginx/sites-enabled/
sudo rm -f /etc/nginx/sites-enabled/default

# Certificat (Certbot crée les fichiers référencés dans la configuration)
sudo apt install -y certbot python3-certbot-nginx
sudo certbot certonly --nginx -d immo.example.ci -d www.immo.example.ci
sudo nginx -t && sudo systemctl reload nginx
sudo certbot renew --dry-run      # le renouvellement automatique est installé par le paquet
```

### 5. Supervisor : Reverb et file d'attente

```bash
sudo cp deploy/supervisor/immo-pwa.conf /etc/supervisor/conf.d/immo-pwa.conf
sudo nano /etc/supervisor/conf.d/immo-pwa.conf     # chemin et utilisateur
sudo supervisorctl reread && sudo supervisorctl update
sudo supervisorctl status immo-pwa:*               # immo-reverb RUNNING, immo-queue_00/01 RUNNING
```

### 6. Planificateur (cron)

Il supprime chaque nuit les statistiques de visite de plus de 12 mois :

```bash
sudo crontab -u www-data -e
# ajouter :
* * * * * cd /var/www/immo-pwa && php artisan schedule:run >> /dev/null 2>&1
```

### 7. Vérifications finales

- [ ] `https://immo.example.ci` s'ouvre et `http://` redirige vers HTTPS
- [ ] `curl -I https://immo.example.ci` affiche `Strict-Transport-Security`, `Content-Security-Policy` et `X-Content-Type-Options`
- [ ] DevTools → Application → Manifest : aucune erreur, l'application est « installable »
- [ ] DevTools → Application → Service workers : `/sw.js` est activé. En cochant « Offline », la page hors-ligne s'affiche sur une page jamais visitée
- [ ] Créer une annonce avec photos : les miniatures WebP apparaissent après quelques secondes (worker)
- [ ] Ajouter une vidéo : le poster est généré (ffmpeg)
- [ ] Messagerie : client et admin dans deux navigateurs. Les messages arrivent instantanément, et « écrit… » puis ✓✓ s'affichent
- [ ] Notifications push : activer dans l'admin, fermer l'onglet, envoyer un message depuis un compte client
- [ ] `https://immo.example.ci/storage/` ne liste pas les fichiers, et un `.php` déposé dans `storage/app/public` n'est pas exécuté (403)
- [ ] `php artisan schedule:list` affiche `model:prune`

### 8. Mettre à jour (à chaque déploiement)

```bash
cd /var/www/immo-pwa
php artisan down --render="errors::503"
git pull
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan migrate --force
php artisan optimize
sudo systemctl reload php8.3-fpm     # vide l'OPcache
php artisan reverb:restart
php artisan queue:restart
php artisan up
```

### 9. Sauvegardes

- [ ] Base de données chaque nuit : `mysqldump --single-transaction immo_pwa | gzip > /backups/immo-$(date +%F).sql.gz`
- [ ] Fichiers : `storage/app/public` (photos et vidéos des annonces) et `storage/app/private` (pièces jointes des messages)
- [ ] Conserver `.env` (clés `APP_KEY` et `VAPID_*`) dans un coffre-fort. Les perdre rend les sessions et les abonnements push invalides.

---

## B. Hébergement mutualisé Hostinger

Pas de processus permanent : la messagerie fonctionne en **mode polling**, et la file d'attente est traitée par une tâche cron.

### 1. Prérequis dans hPanel

- [ ] **Avancé → Configuration PHP** : PHP 8.3, extensions `gd`, `intl`, `mbstring`, `zip`, `bcmath`, `fileinfo`, `pdo_mysql`, `gmp`. Options : `upload_max_filesize=110M`, `post_max_size=120M`, `memory_limit=512M`, `max_execution_time=120`.
- [ ] **Bases de données → MySQL** : créer la base et l'utilisateur.
- [ ] **Sécurité → SSL** : activer le certificat gratuit et forcer HTTPS.
- [ ] **Avancé → Accès SSH** : activer (pour Composer et Artisan).

### 2. Envoi du code

Le build front se fait **sur votre machine**, car Node.js n'est généralement pas disponible sur le mutualisé :

```bash
# En local
npm ci && npm run build
composer install --no-dev --optimize-autoloader
```

Envoyez tout le projet, **y compris** `public/build`, `public/sw.js`, `public/icons`, `public/splash` et `vendor`, mais **sans** `node_modules` ni `.env`. Placez-le dans `~/domains/votre-domaine.ci/immo-pwa` (hors de `public_html`).

### 3. Racine web sur `/public`

La seule partie accessible depuis Internet doit être le dossier `public`. Selon votre offre, faites l'un des choix suivants :

- **Option 1 (recommandée)** : remplacez `public_html` par un lien vers le dossier `public` :

```bash
cd ~/domains/votre-domaine.ci
mv public_html public_html.old
ln -s immo-pwa/public public_html
```

- **Option 2**, si les liens symboliques sont refusés : placez le projet **dans** `public_html` et copiez `deploy/hostinger/.htaccess-racine` vers `public_html/.htaccess`. Toutes les requêtes sont alors redirigées vers `public/`, et les fichiers sensibles sont bloqués.

### 4. Configuration (SSH)

```bash
cd ~/domains/votre-domaine.ci/immo-pwa
cp .env.example .env && nano .env
```

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://votre-domaine.ci
SESSION_SECURE_COOKIE=true
DB_HOST=localhost
DB_DATABASE=u123456789_immo
DB_USERNAME=u123456789_immo
DB_PASSWORD=…
CHAT_DRIVER=polling
BROADCAST_CONNECTION=log
QUEUE_CONNECTION=database          # ou "sync" si vous ne pouvez pas créer de tâche cron
MAIL_MAILER=smtp
MAIL_HOST=smtp.hostinger.com
MAIL_PORT=465
MAIL_SCHEME=smtps
```

```bash
php artisan key:generate
php artisan webpush:vapid
php artisan migrate --force
php artisan db:seed --class=RoleSeeder --force
php artisan db:seed --class=AdminSeeder --force
php artisan db:seed --class=QuickReplySeeder --force
php artisan storage:link
php artisan optimize
chmod -R 775 storage bootstrap/cache
```

Si `storage:link` échoue (fonction `symlink` désactivée), créez le lien depuis le gestionnaire de fichiers de hPanel : `public/storage` vers `storage/app/public`. À défaut, demandez-le au support Hostinger.

Le fichier `storage/app/public/.htaccess` (fourni) empêche l'exécution de tout script dans les fichiers envoyés. Vérifiez qu'il est bien présent sur le serveur.

### 5. Tâches cron (hPanel → Avancé → Tâches cron)

Deux tâches, chacune **toutes les minutes** :

```text
cd /home/u123456789/domains/votre-domaine.ci/immo-pwa && php artisan schedule:run >> /dev/null 2>&1
cd /home/u123456789/domains/votre-domaine.ci/immo-pwa && php artisan queue:work --stop-when-empty --max-time=50 --tries=3 >> /dev/null 2>&1
```

La seconde traite les conversions d'images et les notifications push. Sans elle, utilisez `QUEUE_CONNECTION=sync` : l'enregistrement d'une annonce sera alors plus lent.

### 6. Limites du mode mutualisé

- Pas de Reverb, donc la messagerie est rafraîchie toutes les 5 s (chat ouvert et visible) et toutes les 20 s (liste des conversations). Le compteur de non-lus est recalculé à chaque navigation (cache de 30 s). Pas d'indicateur « en train d'écrire… ».
- ffmpeg est généralement absent, donc pas de poster automatique pour les vidéos (elles restent lisibles).
- Les notifications push fonctionnent, via la tâche cron de la file d'attente.

### 7. Mettre à jour

En local : `npm run build` et `composer install --no-dev --optimize-autoloader`. Envoyez les fichiers modifiés, puis en SSH :

```bash
php artisan migrate --force && php artisan optimize
```

---

## C. Performances

### Commandes de production (à chaque déploiement)

```bash
composer install --no-dev --optimize-autoloader
npm ci && npm run build          # génère aussi les .gz et .br de public/build
php artisan optimize             # = config:cache + route:cache + view:cache + event:cache
rm -rf storage/framework/cache/icons   # uniquement après une mise à jour de Flux (cache des icônes SVG)
```

`php artisan optimize` peut être remplacé par les commandes séparées : `config:cache`, `route:cache`, `view:cache` et `event:cache`. Après une modification du `.env`, relancez `php artisan config:cache`.

### OPcache (indispensable)

Sans OPcache, PHP relit et recompile des centaines de fichiers à chaque requête. Sur EnPix, le rendu d'une icône passe de 13 ms à 0,6 ms une fois OPcache activé.

`/etc/php/8.3/fpm/conf.d/99-enpix.ini` (VPS) ou **hPanel → Configuration PHP → Options** (Hostinger) :

```ini
zend_extension=opcache
opcache.enable=1
opcache.memory_consumption=192
opcache.interned_strings_buffer=16
opcache.max_accelerated_files=20000
opcache.validate_timestamps=0     ; production : recharger PHP-FPM à chaque déploiement
opcache.revalidate_freq=0
opcache.save_comments=1           ; requis par Livewire (attributs PHP)
opcache.jit=tracing
opcache.jit_buffer_size=64M
realpath_cache_size=4096K
realpath_cache_ttl=600
```

Avec `validate_timestamps=0`, rechargez PHP après chaque mise à jour : `sudo systemctl reload php8.3-fpm`.

**En local (Windows)**, OPcache est désactivé dans `C:\php\php.ini`. Pour l'activer, retirez le `;` devant `zend_extension=opcache` et `opcache.enable=1`, puis gardez `opcache.validate_timestamps=1` pour que vos modifications soient prises en compte.

### Compression et cache navigateur

- **Nginx** : `immo-pwa.conf` sert les fichiers pré-compressés (`gzip_static`) ; Brotli est prêt à décommenter si le module est installé. `pwa.conf` fixe le cache : 1 an immuable pour `/build/assets` et `/fonts`, 30 jours pour `/images` et `/storage`, 7 jours pour les icônes, aucun cache pour `sw.js`.
- **Hostinger (LiteSpeed)** : `public/.htaccess` applique les mêmes règles (compression `mod_deflate` / Brotli, en-têtes `Cache-Control`). Vérifiez avec `curl -sI -H "Accept-Encoding: br" https://votre-domaine.ci/build/assets/app-xxxx.js`.

### Service worker

Il est désactivé en développement (`npm run dev`) et n'est généré que par `npm run build`. Il pré-cache uniquement le « shell » (CSS/JS, police, logo, icônes, page `/offline`, environ 220 Ko). Les pages utilisent NetworkFirst, les images StaleWhileRevalidate (100 entrées max). `/admin`, `/livewire`, `/broadcasting`, `/messages` et `/login` ne sont jamais mis en cache.

Pour désinscrire un ancien service worker dans Chrome (s'il sert une version périmée en local) :

1. Ouvrir DevTools (F12) → onglet **Application**.
2. **Service Workers** → cliquer sur **Unregister**.
3. **Storage** → cocher tout → **Clear site data**.
4. Recharger la page avec Ctrl+Shift+R.

---

## D. Mise à jour « Espace vendeurs » (Hostinger, PHP 8.3)

Toutes les migrations sont sûres sur des données existantes :
- les statuts actuels des annonces sont conservés ;
- les annonces existantes sont attribuées au premier administrateur ;
- toutes les conversations existantes deviennent des conversations « client ».

1. **Avant tout** : sauvegardez la base (hPanel → Bases de données → phpMyAdmin → Exporter).
2. Envoyez les fichiers (avec `public/build`), puis en SSH, dans le dossier du projet :

```bash
/opt/alt/php83/usr/bin/php artisan down
/opt/alt/php83/usr/bin/php artisan migrate --force
/opt/alt/php83/usr/bin/php artisan db:seed --class=RoleSeeder --force
/opt/alt/php83/usr/bin/php artisan optimize:clear
/opt/alt/php83/usr/bin/php artisan optimize
/opt/alt/php83/usr/bin/php artisan up
```

3. Dans `.env`, renommez `IMMO_PHONE` en `AGENCY_PHONE` (l'ancien nom reste accepté), puis relancez `optimize`.
4. La tâche cron `queue:work` doit rester active : les notifications par e-mail des vendeurs et des admins passent par la file d'attente.

---

## Rappels de sécurité

- `APP_DEBUG=false` en production, et `.env` jamais accessible depuis Internet (racine web = `/public`).
- Changer le mot de passe du compte admin créé par le seeder.
- Limites en place :

  | Action | Limite |
  | --- | --- |
  | Connexion | 5 tentatives par e-mail et par IP |
  | Inscription | 5 par heure et par IP, avec champ piège (honeypot) et délai minimal |
  | Messages | 20 par minute et par utilisateur |
  | Envois de fichiers | 120 par minute |

- Les fichiers envoyés sont contrôlés sur leur contenu réel (pas seulement l'extension) et renommés aléatoirement. Les pièces jointes des messages sont sur un disque privé, servies uniquement aux participants de la conversation.
