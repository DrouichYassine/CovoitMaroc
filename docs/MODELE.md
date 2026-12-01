# Modèle de données — CovoitMaroc (Sujet 3)

## Diagramme entité-association

```mermaid
erDiagram
    USER ||--o{ VEHICLE : "possède"
    USER ||--o{ TRIP : "conduit"
    USER ||--o{ BOOKING : "réserve"
    USER ||--o{ REVIEW : "rédige"
    USER ||--o{ REVIEW : "reçoit"
    VEHICLE ||--o{ TRIP : "utilisé_sur"
    TRIP ||--|{ TRIP_STOP : "comporte_étapes"
    CITY ||--o{ TRIP_STOP : "situe"
    TRIP ||--o{ BOOKING : "reçoit"
    TRIP_STOP ||--o{ BOOKING : "étape_montée"
    TRIP_STOP ||--o{ BOOKING : "étape_descente"
    BOOKING ||--o{ REVIEW : "génère"
    USER ||--o{ TRIP_REQUEST : "demande"
    USER ||--o{ TRIP_REQUEST : "prend_en_charge"
    CITY ||--o{ TRIP_REQUEST : "départ_souhaité"
    CITY ||--o{ TRIP_REQUEST : "arrivée_souhaitée"
    TRIP ||--o| TRIP_REQUEST : "issu_de"

    USER {
        int id PK
        string email UK
        json roles
        string password
        string first_name
        string last_name
        string phone
        text bio
        decimal average_rating
        int ratings_count
        int driver_cancellations_count
        bool is_verified
        datetime created_at
    }

    VEHICLE {
        int id PK
        int owner_id FK
        string brand
        string model
        string color
        string plate_number
        int total_seats
        json comfort_options
        datetime created_at
    }

    CITY {
        int id PK
        string name
        string slug UK
        string region
        float latitude
        float longitude
        bool is_popular
    }

    TRIP {
        int id PK
        int driver_id FK
        int vehicle_id FK
        string status
        int total_seats
        float total_distance_km
        int total_duration_minutes
        int suggested_total_price_mad
        json route_geometry
        bool instant_booking
        text notes
        datetime cancelled_at
        string cancellation_reason
        datetime created_at
    }

    TRIP_STOP {
        int id PK
        int trip_id FK
        int city_id FK
        int stop_order
        string meeting_point
        datetime departure_at
        float distance_from_origin_km
        int duration_from_origin_minutes
        int cumulative_price_mad
    }

    BOOKING {
        int id PK
        string reference UK
        int trip_id FK
        int passenger_id FK
        int departure_stop_id FK
        int arrival_stop_id FK
        int seats_booked
        int unit_price_mad
        int total_price_mad
        string status
        string payment_status
        int refund_amount_mad
        datetime booked_at
        datetime cancelled_at
        string cancellation_reason
    }

    REVIEW {
        int id PK
        int trip_id FK
        int booking_id FK
        int author_id FK
        int target_id FK
        string direction
        int rating
        text comment
        datetime created_at
    }

    TRIP_REQUEST {
        int id PK
        int passenger_id FK
        int departure_city_id FK
        int arrival_city_id FK
        string departure_meeting_point
        string arrival_meeting_point
        datetime desired_departure_at
        int seats_requested
        int max_price_mad
        text notes
        string status
        int accepted_by_driver_id FK
        int created_trip_id FK
        datetime accepted_at
        datetime created_at
    }
```

## Justification des choix de modélisation

### 1. Rôles distincts Passager / Conducteur & Compte évolutif (`User`)
- Un **Passager / Client** (`ROLE_PASSENGER`) accède à la recherche, aux réservations et à la création de demandes de trajet (`TripRequest`), sans voir les écrans de publication conducteur.
- Un **Conducteur** (`ROLE_DRIVER`) gère ses véhicules, publie des trajets multi-étapes et peut prendre en charge les demandes de clients (`TripRequestService::acceptRequest()`).
- Une même personne peut activer les deux rôles à l'inscription ou depuis son profil (`/profile`), et l'administrateur (`ROLE_ADMIN`) gère le back-office (`/admin`). La note agrégée (`average_rating`, `ratings_count`) est dénormalisée sur `User` et recalculée transactionnellement à chaque nouvel avis ou suppression administrative.

### 2. Trajets multi-étapes ordonnés (`Trip` & `TripStop`)
Plutôt que de limiter un trajet à un couple `(départ, arrivée)` fixe, un `Trip` possède une liste ordonnée d'étapes (`TripStop`) contrainte par un index unique `(trip_id, stop_order)`.
- L'étape `0` représente le départ (`cumulative_price_mad = 0`).
- Les étapes `1..N-1` représentent les arrêts intermédiaires.
- L'étape `N` représente l'arrivée finale.

Ce modèle permet en $O(1)$ de calculer le prix de n'importe quel sous-trajet $(i \to j)$ par différence :
$$\text{prix}(i \to j) = \text{stop}[j].\text{cumulative\_price\_mad} - \text{stop}[i].\text{cumulative\_price\_mad}$$

### 3. Capacité par tronçon élémentaire et anti-surréservation
Une réservation (`Booking`) référence `departure_stop_id` ($s$) et `arrival_stop_id` ($e$) avec $s < e$. Les places sont suivies par tronçon atomique $L_k = [k, k+1)$. Pour un segment demandé $[s, e)$, le nombre de places disponibles vaut :
$$\text{placesDisponibles}(s, e) = \text{trip.totalSeats} - \max_{k \in [s, e-1]} \sum_{b \in \text{actives},\; b.s \le k < b.e} b.\text{seatsBooked}$$
Lors de toute réservation ou annulation, `BookingService` et `CancellationService` acquièrent un verrou pessimiste MySQL (`SELECT ... FOR UPDATE` via `LockMode::PESSIMISTIC_WRITE`) sur la ligne `Trip` afin d'éliminer toute condition de concurrence.

### 4. Traçabilité financière simulée (`Booking`)
Le prix unitaire (`unit_price_mad`), le montant payé (`total_price_mad`), l'état du paiement simulé (`payment_status`) et le montant remboursé (`refund_amount_mad`) sont figés sur la réservation. Une modification ultérieure du tarif sur le trajet n'altère jamais une réservation déjà confirmée.

### 5. Avis bidirectionnels sans doublon (`Review`)
Une contrainte d'unicité `(booking_id, direction)` garantit au niveau base de données qu'un passager ne peut évaluer le conducteur qu'une fois par réservation (`PASSENGER_TO_DRIVER`), et réciproquement (`DRIVER_TO_PASSENGER`), uniquement lorsque le trajet est au statut `COMPLETED`.
