# Journal des décisions & Questions à trancher — Sujet 3

## Réponses aux « Questions à trancher »

### 1. Une place libérée à une étape intermédiaire peut-elle être revendue pour la suite du trajet ?
**Décision : Oui.**
- **Justification** : C'est le principe fondamental d'un covoiturage avec étapes (ex. `Agadir → Essaouira → Marrakech → Casablanca`). Un passager qui descend à Essaouira libère physiquement son siège dans le véhicule pour les tronçons suivants (`Essaouira → Marrakech → Casablanca`).
- **Implémentation** : `SeatAvailabilityService` calcule l'occupation pour chaque tronçon atomique $[k, k+1)$. Lorsqu'une recherche ou réservation porte sur $[s, e)$, seul le maximum d'occupation sur les tronçons $k \in [s, e-1]$ contraint les places disponibles.

### 2. Comment se calcule le prix d'une portion de trajet ?
**Décision : Tarification cumulative par étape, suggérée par la distance routière OSRM et ajustable par le conducteur.**
- **Justification** : Chaque `TripStop` porte un `cumulativePriceMad` (en dirhams entiers, `0` au départ). Le prix d'une portion $(i \to j)$ vaut `stop[j].cumulativePriceMad - stop[i].cumulativePriceMad`. Ce modèle garantit la cohérence additive entre segments (le trajet complet coûte exactement la somme des tronçons consécutifs) et reste lisible pour le conducteur lors de la saisie.
- **Formule de suggestion (`PricingSuggestionService`)** : `0,45 MAD/km` sur la distance routière cumulée fournie par OSRM, arrondi au multiple de 5 MAD le plus proche, avec un plancher de `20 MAD`. Ex. : `Agadir → Essaouira` (175 km) → `80 MAD` ; `Agadir → Marrakech` (250 km) → `115 MAD`.

### 3. Que se passe-t-il quand le conducteur modifie un horaire ou supprime une étape après des réservations ?
**Décision : Verrouillage structurel strict et tolérance horaire bornée à ±15 minutes.**
- **Justification** : Supprimer ou réordonner une étape après qu'un passager a réservé casserait son contrat de transport (`departure_stop_id` / `arrival_stop_id`). Décaler brutalement l'horaire sans accord compromet son organisation.
- **Règle appliquée (`TripManagementService`)** :
  - Tant qu'aucune réservation `CONFIRMED` n'existe, le conducteur peut tout modifier librement.
  - Dès qu'au moins une réservation active existe : la suppression, l'ajout ou le changement de ville d'une étape sont bloqués (`TripModificationLockedException`), et le décalage horaire est plafonné à **±15 minutes** par étape. Pour un changement plus important, le conducteur doit annuler le trajet (ce qui déclenche le remboursement à 100 % des passagers) et en publier un nouveau.

### 4. Un passager peut-il réserver plusieurs places en une fois ?
**Décision : Oui.**
- **Justification** : Un passager voyageant à deux ou en famille doit pouvoir réserver `seatsBooked >= 1` en une seule transaction atomique, dans la limite de `availableSeats(from, to)`.
- **Implémentation** : `BookingService::book()` vérifie `seatsBooked >= 1` et `seatsBooked <= availableSeats` sous verrou `LockMode::PESSIMISTIC_WRITE`, multiplie `unitPriceMad * seatsBooked` et déduit ces places de tous les tronçons $[s, e-1]$.

### 5. Qui note qui, et quand ?
**Décision : Évaluation mutuelle bidirectionnelle, uniquement après achèvement effectif du trajet (`TripStatus::COMPLETED`).**
- **Justification** : Le conducteur et chaque passager ayant voyagé doivent pouvoir évaluer leur expérience réciproque (ponctualité, conduite, respect). En revanche, autoriser les avis avant la fin du trajet ou sur des réservations annulées exposerait la plateforme à des avis abusifs.
- **Implémentation (`ReviewService`)** :
  - `PASSENGER_TO_DRIVER` : le passager note le conducteur (1 à 5 étoiles + commentaire optionnel).
  - `DRIVER_TO_PASSENGER` : le conducteur note chacun de ses passagers confirmés.
  - Contrainte unique `(booking_id, direction)` en base empêchant tout doublon.

---

## Journal des décisions techniques (daté)

### 2026-12-01 — Choix du verrouillage pessimiste MySQL (`SELECT ... FOR UPDATE`)
Pour satisfaire l'exigence « aucune surréservation, même quand deux passagers réservent au même moment », nous verrouillons la ligne `Trip` parente dans `BookingService::book()` et `CancellationService::cancelByPassenger()` via `EntityManagerInterface::find(Trip::class, $id, LockMode::PESSIMISTIC_WRITE)`. Toutes les réservations actives du trajet sont lues *après* acquisition du verrou dans la même transaction MySQL, garantissant la sérialisation stricte des écritures concurrentes sur un même trajet sans bloquer les autres trajets.

### 2026-12-01 — Règles d'annulation différenciées (Passager vs Conducteur)
- **Passager** :
  - `> 24h` avant le départ de son étape : remboursement intégral **100 %** (`REFUNDED_FULL`).
  - `2h à 24h` avant le départ : remboursement partiel **50 %** (`REFUNDED_PARTIAL`).
  - `< 2h` avant le départ : aucun remboursement **0 %** (`NO_REFUND`), mais les places sont immédiatement libérées et revendables.
  - Après l'heure de départ : annulation refusée.
- **Conducteur** :
  - L'annulation d'un trajet publié passe toutes les réservations `CONFIRMED` en `CANCELLED_BY_DRIVER` avec remboursement **100 %** (`REFUNDED_FULL`) sans condition de délai, et incrémente `driverCancellationsCount` sur le profil public pour responsabiliser les conducteurs.

### 2026-12-01 — Utilisation responsable de Nominatim et OSRM + Fallback Haversine
- Envoi systématique d'un `User-Agent` dédié (`OSM_USER_AGENT`), limitation stricte à **1 req/sec** sur Nominatim via Symfony `RateLimiter`, et mise en cache longue durée (`30 jours` pour Nominatim, `7 jours` pour OSRM).
- En cas d'indisponibilité réseau ou de timeout d'OSRM, `OsrmClient` bascule automatiquement sur un calcul Haversine × `1,25` (facteur de tortuosité routière à 75 km/h) avec un drapeau `isFallback: true` afin de ne jamais bloquer la publication de trajet.

### 2026-12-01 — Front-end Twig + Bootstrap 5 + AssetMapper + Leaflet (mobile-first)
Choix de Symfony AssetMapper et Stimulus (sans build Node.js/Webpack) pour conserver un conteneur PHP léger, rapide à construire et simple à maintenir en Docker. L'interface est adaptée aux smartphones avec un menu tiroir latéral Bootstrap (`offcanvas-lg`) et des cartes Leaflet isolées (`isolation: isolate`).

### 2026-12-01 — Séparation stricte des rôles et workflow « Demande de trajet » (`TripRequest`)
- **Décision** : Chaque rôle (`ROLE_PASSENGER`, `ROLE_DRIVER`, `ROLE_ADMIN`) dispose de ses propres menus, pages d'accueil et routes protégées (`403` croisé) afin qu'un utilisateur ne voie que les actions qui le concernent.
- **Demande client → prise en charge conducteur** : Un passager ne trouvant pas de trajet à son horaire peut publier une `TripRequest` (tous champs obligatoires sauf budget indicatif et précisions, avec exclusion mutuelle ville de départ/arrivée). Un conducteur peut l'accepter en un clic (`TripRequestService::acceptRequest` sous verrou `PESSIMISTIC_WRITE`), créant atomiquement le `Trip`, les `TripStop`s OSRM et la `Booking` confirmée du client.

### 2026-12-01 — Prix total unique à la publication avec proratisation OSRM
Pour simplifier la saisie conducteur sur `/driver/trips/new`, le conducteur saisit un **tarif total unique** (pré-rempli par OSRM à `0,45 MAD/km`). Lorsqu'il existe des étapes intermédiaires, le contrôleur calcule automatiquement le `cumulativePriceMad` de chaque arrêt intermédiaire au prorata de sa distance routière réelle depuis l'origine (arrondi à 5 MAD).

### 2026-12-01 — Protection CSRF en session & sécurité applicative
Passage de la configuration CSRF *stateless* par défaut de Symfony 7.4 à la protection CSRF classique en session (`framework.csrf_protection: true`) afin d'éviter toute dépendance fragile au chargement paresseux JS sur `/login`. Ajout d'une suite dédiée de tests sécurité (SQLi, XSS, CSRF, IDOR, mass assignment, redirections ouvertes, falsification de paramètres).

### 2026-12-01 — Modération administrateur des comptes (`isSuspended` & suppression transactionnelle)
- L'administrateur visualise séparément les tableaux **Conducteurs** et **Passagers / Clients** (`/admin/users`) et peut suspendre/réactiver un compte (`UserChecker` bloque immédiatement l'authentification) ou le supprimer définitivement.
- `AdminUserManagementService::deleteUser()` supprime dans une transaction l'ensemble des entités dépendantes (avis, réservations, trajets, demandes, véhicules) et recalcule les notes moyennes des autres utilisateurs affectés.
