# Guide d'installation — CovoitMaroc

## Prérequis

- **Docker Engine** (24+) et **Docker Compose** (`docker compose` v2+)
- Port `8080` disponible sur la machine hôte (et `3307` pour l'accès optionnel à MySQL depuis l'hôte)

## Installation et lancement en une commande

1. Cloner le dépôt :
   ```bash
   git clone https://github.com/DrouichYassine/CovoitMaroc.git
   cd CovoitMaroc
   ```
2. (Optionnel) Copier `.env.example` vers `.env.local` si vous souhaitez personnaliser les variables (ex. `OSM_USER_AGENT`) :
   ```bash
   cp .env.example .env.local
   ```
3. Construire et démarrer les conteneurs (`MySQL 8`, `PHP 8.4-FPM`, `Nginx`) :
   ```bash
   docker compose up -d --build
   ```

Au premier démarrage, le script d'entrée `docker/php/entrypoint.sh` exécute automatiquement :
- `composer install` si `vendor/` est absent ;
- l'attente de disponibilité de MySQL 8 ;
- `php bin/console doctrine:migrations:migrate --no-interaction` ;
- `php bin/console doctrine:fixtures:load --no-interaction` si la table `user` est vide (`AUTO_SEED_DEMO_DATA=true`) ;
- `php bin/console asset-map:compile`.

4. Ouvrir **http://localhost:8080** dans votre navigateur.

---

## Comptes de démonstration

Tous les comptes utilisent le mot de passe **`Demo2026!`** :

- **Administrateur** : `admin@covoit-maroc.ma` (back-office sur `/admin`)
- **Conductrice (Agadir → Essaouira → Marrakech → Casablanca)** : `salma@covoit-maroc.ma`
- **Conducteur** : `youssef@covoit-maroc.ma`
- **Conducteur** : `karim@covoit-maroc.ma`
- **Passagère** : `nadia@covoit-maroc.ma`
- **Passager** : `omar@covoit-maroc.ma`

---

## Exécution des tests automatisés

La base dédiée `covoiturage_test` est créée automatiquement par `docker/mysql/init.sql`. Pour exécuter la suite PHPUnit complète :

```bash
docker compose exec php php bin/console doctrine:migrations:migrate --env=test --no-interaction
docker compose exec php php bin/phpunit
```

---

## Commandes utiles

- Voir les logs applicatifs : `docker compose logs -f php nginx`
- Réinitialiser complètement la base et recharger les données de démo :
  ```bash
  docker compose exec php php bin/console doctrine:fixtures:load --no-interaction
  ```
- Arrêter et supprimer les volumes (remise à zéro complète) :
  ```bash
  docker compose down -v
  ```

---

## Dépannage courant

- **Le port 8080 est déjà utilisé** : modifiez `"8080:80"` dans `compose.yaml` (ex. `"8090:80"`) puis relancez `docker compose up -d`.
- **Erreur d'initialisation MySQL après un arrêt brutal** : exécutez `docker compose down -v && docker compose up -d --build` pour recréer un volume MySQL propre.
- **L'API OSRM ou Nominatim est lente / hors-ligne** : l'application bascule automatiquement sur le calculateur interne Haversine (`isFallback: true`) afin de permettre la création de trajets même sans accès Internet.
