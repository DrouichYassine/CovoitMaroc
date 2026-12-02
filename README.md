# CovoitMaroc — Plateforme de covoiturage régional (Sujet 3)

Application web réalisée dans le cadre du **PFE Challenge EMC** avec **Symfony 7.4**, **PHP 8.4**, **MySQL 8**, **Doctrine ORM & Migrations**, **Bootstrap 5**, **Stimulus** et les API ouvertes **OpenStreetMap (Nominatim & OSRM)** + **Leaflet**.

## Niveaux atteints (5 / 5)

- [x] **Niveau 1 — Modéliser** : Schéma MySQL 8 complet (`User`, `Vehicle`, `City`, `Trip`, `TripStop`, `Booking`, `Review`, `TripRequest`), migrations Doctrine, fixtures réalistes (16 villes marocaines, trajets multi-étapes, demandes clients, réservations partielles, avis) et back-office d'administration (`/admin`).
- [x] **Niveau 2 — Faire respecter les règles** :
  - Disponibilité des places calculée par tronçon élémentaire $[k, k+1)$ avec revente automatique des places libérées aux étapes intermédiaires.
  - Verrouillage pessimiste MySQL (`LockMode::PESSIMISTIC_WRITE` / `SELECT ... FOR UPDATE`) empêchant toute surréservation concurrente et toute double prise en charge d'une demande client.
  - Règles d'annulation différenciées (passager : 100 % > 24h, 50 % 2h–24h, 0 % < 2h ; conducteur : remboursement 100 % de tous les passagers).
  - Verrouillage des modifications d'étapes après réservation et avis bidirectionnels uniquement après trajet `COMPLETED`.
  - Suite de tests unitaires et fonctionnels PHPUnit sur base MySQL dédiée.
- [x] **Niveau 3 — En faire un produit** : Séparation stricte des espaces Client/Passager (`ROLE_PASSENGER`), Conducteur (`ROLE_DRIVER`) et Admin (`ROLE_ADMIN`), demandes de trajets publiées par les clients et prises en charge en un clic par un conducteur, recherche multi-critères par segment et date, fiche trajet avec carte Leaflet et sélecteur dynamique de tronçon, espace conducteur (véhicules, publication multi-étapes, demandes clients, clôture de trajet), espace passager, profils publics notés.
- [x] **Niveau 4 — S'ouvrir au monde** : Géocodage **Nominatim** (limité à 1 req/s, User-Agent dédié, cache 30 jours) et calcul d'itinéraire routier **OSRM** multi-étapes (cache 7 jours + fallback Haversine) avec suggestion de prix à `0,45 MAD/km`.
- [x] **Niveau 5 — Livrer** : Stack Docker complète (`compose.yaml` avec MySQL 8, PHP 8.4-FPM, Nginx), migrations et fixtures automatiques au démarrage, guide `INSTALL.md`.

## Lancement rapide (Docker)

```bash
docker compose up -d --build
```

L'application est immédiatement accessible sur **http://localhost:8080** (les migrations et les données de démonstration s'appliquent automatiquement au premier démarrage).

Voir [INSTALL.md](INSTALL.md) pour les instructions détaillées, les comptes de démonstration et le dépannage.

## Comptes de démonstration

Mot de passe commun : `Demo2026!`

| Rôle | Email | Description |
|---|---|---|
| Administrateur | `admin@covoit-maroc.ma` | Accès au back-office `/admin` |
| Conductrice | `salma@covoit-maroc.ma` | Véhicule Dacia Sandero, trajets Agadir ↔ Casablanca |
| Conducteur | `youssef@covoit-maroc.ma` | Véhicule Renault Clio 5, trajets Agadir ↔ Marrakech / Ouarzazate |
| Conducteur | `karim@covoit-maroc.ma` | Véhicule Peugeot 2008, trajets Marrakech ↔ Fès |
| Passagère | `nadia@covoit-maroc.ma` | Réservations en cours et trajet terminé prêt pour dépôt d'avis |

## Aperçus de l'application

### Page d'accueil publique
![Accueil public CovoitMaroc](docs/screenshots/01-accueil-public.jpg)

### Espace Passager (Client)
![Espace Passager CovoitMaroc](docs/screenshots/02-espace-passager.jpg)

### Espace Conducteur
![Espace Conducteur CovoitMaroc](docs/screenshots/03-espace-conducteur.jpg)

### Back-office Administrateur
![Back-office Administrateur CovoitMaroc](docs/screenshots/04-backoffice-admin.png)

## Tests automatisés

```bash
docker compose exec php php bin/phpunit
```

## Documentation complémentaire

- [Modèle de données & diagramme Mermaid](docs/MODELE.md)
- [Décisions d'architecture & « Questions à trancher »](docs/DECISIONS.md)
- [Guide d'installation pas à pas](INSTALL.md)
- [Énoncé original du challenge](docs/enonce/md/sujet-3-covoiturage.md)
