# 📊 Résumé visuel - Architecture du système JWT

## 🏗️ Architecture globale

```
┌─────────────────────────────────────────────────────────────────┐
│                                                                 │
│                    APPLICATION FLUTTER                          │
│                                                                 │
│  ┌────────────────────────────────────────────────────────┐   │
│  │  SharedPreferences                                     │   │
│  │  - accessToken        (JWT, 15 min)                   │   │
│  │  - refreshToken       (SHA256, 30 jours)             │   │
│  │  - expiresAt          (timestamp)                     │   │
│  └────────────────────────────────────────────────────────┘   │
│  ┌────────────────────────────────────────────────────────┐   │
│  │  AuthService                                           │   │
│  │  - login()                                             │   │
│  │  - refreshAccessToken()                                │   │
│  │  - logout()                                            │   │
│  │  - isAccessTokenExpired()                              │   │
│  └────────────────────────────────────────────────────────┘   │
│  ┌────────────────────────────────────────────────────────┐   │
│  │  ApiClient                                             │   │
│  │  - get() / post() / patch()  (auto-refresh)           │   │
│  └────────────────────────────────────────────────────────┘   │
│                                                                 │
└─────────────────────┬───────────────────────────────────────────┘
                      │
                      │ HTTPS
                      │ Authorization: Bearer <accessToken>
                      │
                      ▼
┌─────────────────────────────────────────────────────────────────┐
│                                                                 │
│               SYMFONY API (Serveur backend)                     │
│                                                                 │
│  ┌────────────────────────────────────────────────────────┐   │
│  │  AuthController                                        │   │
│  │  POST /api/v1/auth/login          → (accessToken +   │   │
│  │  POST /api/v1/auth/refresh        → refreshToken)    │   │
│  │  POST /api/v1/auth/logout         → Révoque tout    │   │
│  │  POST /api/v1/auth/logout-device  → Révoque 1       │   │
│  │  GET  /api/v1/auth/verify         → Vérifie token   │   │
│  └────────────────────────────────────────────────────────┘   │
│  ┌────────────────────────────────────────────────────────┐   │
│  │  Endpoints protégés (tout /api/v1/mobile/*)           │   │
│  │  - ApiAuthenticationListener (middleware)              │   │
│  │  - Vérifie le token à chaque requête                   │   │
│  │  - 401 si token invalide/expiré                        │   │
│  └────────────────────────────────────────────────────────┘   │
│  ┌────────────────────────────────────────────────────────┐   │
│  │  JwtTokenService                                       │   │
│  │  - generateTokenPair() → (accessToken, refreshToken)  │   │
│  │  - validateAndDecode() → Vérifie JWT                  │   │
│  │  - revokeAllUserTokens() → Logout complet             │   │
│  └────────────────────────────────────────────────────────┘   │
│                                                                 │
└─────────────────────┬───────────────────────────────────────────┘
                      │
                      │ SQL
                      │
                      ▼
┌─────────────────────────────────────────────────────────────────┐
│                                                                 │
│                   MYSQL DATABASE                                │
│                                                                 │
│  ┌────────────────────────────────────────────────────────┐   │
│  │  user                                                  │   │
│  │  - id                                                  │   │
│  │  - username                                            │   │
│  │  - password (hashed)                                   │   │
│  │  - email                                               │   │
│  │  - roles                                               │   │
│  │  - enabled                                             │   │
│  └────────────────────────────────────────────────────────┘   │
│  ┌────────────────────────────────────────────────────────┐   │
│  │  refresh_token        (NEW!)                           │   │
│  │  - id                                                  │   │
│  │  - user_id (FK)                                        │   │
│  │  - token (SHA256)                                      │   │
│  │  - expires_at                                          │   │
│  │  - issued_at                                           │   │
│  │  - user_agent (device tracking)                        │   │
│  │  - ip_address (security)                               │   │
│  │  - revoked (boolean)                                   │   │
│  └────────────────────────────────────────────────────────┘   │
│                                                                 │
└─────────────────────────────────────────────────────────────────┘
```

---

## 🔄 Fluxes d'authentification

### 1️⃣ Login

```
Flutter                        Symfony                       MySQL
  │                              │                            │
  │─── POST /login ─────────────▶│                            │
  │    {username, password}      │                            │
  │                              │─ Vérifier credentials ───▶ │
  │                              │◀─ User data ─────────────│
  │                              │                            │
  │                              │─ Créer accessToken        │
  │                              │─ Créer refreshToken       │
  │                              │─ Sauvegarder in BD ──────▶│
  │                              │                            │
  │◀─ 200 OK ─────────────────── │◀─ Confirmation ─────────│
  │  {accessToken,               │                            │
  │   refreshToken,              │                            │
  │   expiresIn: 900}             │                            │
  │                              │                            │
  ▼ Stockage local               ▼                            ▼
```

### 2️⃣ Utilisation API

```
Flutter                        Symfony                       MySQL
  │                              │                            │
  │─ GET /api/v1/mobile/... ───▶│                            │
  │    + Authorization Bearer    │                            │
  │                              │                            │
  │                              │─ ApiAuthenticationListener │
  │                              │  Extrait token            │
  │                              │  Valide signature         │
  │                              │  Vérifier expiration      │
  │                              │  Vérifier user actif      │
  │                              │                            │
  │                              │─ Exécuter logic ────────▶ │
  │                              │◀─ Données ───────────────│
  │                              │                            │
  │◀─ 200 OK + data ─────────────│                            │
  │                              │                            │
  ▼                              ▼                            ▼
```

### 3️⃣ Refresh avant expiration

```
Flutter                        Symfony                       MySQL
  │ (détecte token expirant)     │                            │
  │                              │                            │
  │─ POST /refresh ──────────────▶│                            │
  │    {refreshToken}            │                            │
  │                              │                            │
  │                              │─ Chercher token in BD ───▶│
  │                              │◀─ Token data ────────────│
  │                              │                            │
  │                              │─ Vérifier:               │
  │                              │  • Pas révoqué          │
  │                              │  • Pas expiré            │
  │                              │  • User actif            │
  │                              │                            │
  │                              │─ Générer nouveau AT      │
  │                              │                            │
  │◀─ 200 OK + token ─────────────│                            │
  │  {accessToken, refreshToken} │                            │
  │                              │                            │
  ▼ Mise à jour local            ▼                            ▼
```

### 4️⃣ Logout

```
Flutter                        Symfony                       MySQL
  │ (utilisateur clique logout)  │                            │
  │                              │                            │
  │─ POST /logout ──────────────▶│                            │
  │    + Authorization Bearer    │                            │
  │                              │                            │
  │                              │─ Vérifier token          │
  │                              │  + Récupérer user        │
  │                              │                            │
  │                              │─ Révoquer ALL tokens ───▶│
  │                              │  WHERE user_id = X       │
  │                              │  SET revoked = true      │
  │                              │◀─ Confirmation ─────────│
  │                              │                            │
  │◀─ 200 OK ─────────────────────│                            │
  │                              │                            │
  ▼ Effacer tokens locaux        ▼                            ▼
  ▼ Redirection login            
```

---

## 📈 Chronologie d'une session

```
Heure  │ Flutter                  │ Symfony                  │ Statut
───────┼──────────────────────────┼──────────────────────────┼─────────────
14:00  │ Login ✓                  │ Génère tokens            │ Connecté
       │ ├─ accessToken   (14:15) │ ├─ AT expiration: 14:15  │ 
       │ └─ refreshToken  (30j)   │ └─ RT stocké in BD       │
───────┼──────────────────────────┼──────────────────────────┼─────────────
14:05  │ POST /api/mobile/... ✓   │ Valide AT (5 min left)   │ Connecté
       │ Inclut accessToken       │ Exécute requête          │
───────┼──────────────────────────┼──────────────────────────┼─────────────
14:10  │ POST /api/mobile/... ✓   │ Valide AT (5 min left)   │ Connecté
───────┼──────────────────────────┼──────────────────────────┼─────────────
14:14  │ Détecte expiration ⚠     │                          │ Rafraîchi
       │ POST /refresh            │ Génère nouveau AT        │ auto
       │ │ ├─ accessToken   (14:29)│ Stocke en mémoire        │
       │ └─ refreshToken  (ancien) │ Retour ancien RT        │
───────┼──────────────────────────┼──────────────────────────┼─────────────
14:25  │ POST /api/mobile/... ✓   │ Valide AT (4 min left)   │ Connecté
───────┼──────────────────────────┼──────────────────────────┼─────────────
14:29  │ Détecte expiration ⚠     │                          │ Rafraîchi
       │ POST /refresh ✓          │ Génère nouveau AT        │ auto
───────┼──────────────────────────┼──────────────────────────┼─────────────
14:50  │ Utilisateur logout       │                          │ 
       │ POST /logout             │ Révoque TOUS les RT      │ Déconnecté
       │ ├─ Efface accessToken    │ UPDATE refresh_token     │
       │ ├─ Efface refreshToken   │ SET revoked = true       │
       │ └─ Redirection login ×   │ WHERE user_id = X        │
───────┴──────────────────────────┴──────────────────────────┴─────────────
```

---

## 🔐 Sécurité - Couches de protection

```
Niveau 1: TRANSPORT (HTTPS)
├─ Chiffrement TLS
├─ Certificat valide
└─ Pas de données sensibles en logs

Niveau 2: ACCESS TOKEN (JWT)
├─ Signé avec clé secrète
├─ Expiration 15 min
├─ Payload: {sub, username, email, roles, exp}
└─ Pas de signature = Rejeté

Niveau 3: REFRESH TOKEN (BD)
├─ Stocké en base de données
├─ Peut être révoqué immédiatement
├─ IP et User-Agent trackés
└─ Expiration 30 jours

Niveau 4: USER VALIDATION
├─ User doit exister
├─ User doit être enabled
├─ Rôles vérifiés
└─ État cohérent

Niveau 5: SESSION MANAGEMENT
├─ Logout = Revocation complète
├─ Logout Device = Revocation partielle
├─ Nettoyage tokens expirés
└─ Pas de session serveur (stateless)
```

---

## 📊 Comparaison avant/après

| Aspect | AVANT | APRÈS |
|--------|-------|-------|
| **Authentification** | Basique | JWT robuste |
| **Token access** | 30 min | 15 min auto-refresh |
| **Révocation** | ❌ Impossible | ✅ Immédiate |
| **Multi-device** | Logout tout | Logout sélectif |
| **Sécurité** | Faible | Production-ready |
| **Scalabilité** | Sessions | Stateless (∞) |
| **UX** | Interruption | Transparence |
| **Suivi** | Aucun | IP + User-Agent |

---

## 🎯 Réponses aux cas d'usage

### Cas 1: Token expiré pendant utilisation
```
❌ AVANT: Utilisateur perd accès, doit se reconnecter
✅ APRÈS: Flutter refresh auto, usage transparent
```

### Cas 2: Utilisateur se déconnecte
```
❌ AVANT: Pas de révocation possible
✅ APRÈS: Tous les tokens révoqués immédiatement
```

### Cas 3: Utilisateur utilise 2 appareils
```
❌ AVANT: Logout = Logout sur tous les appareils
✅ APRÈS: Logout partiel disponible, ou logout complet
```

### Cas 4: Token volé
```
❌ AVANT: Valide 30 jours, impossible à révoquer
✅ APRÈS: Access token: 15 min seulement
           Refresh token: Révoquable à tout moment
```

### Cas 5: Connexion suspecte
```
❌ AVANT: Aucun suivi
✅ APRÈS: IP et User-Agent trackés
           Alerte possible sur connexion anormale
```

---

## 📝 Contenu des tokens

### Access Token (JWT)
```
Header:
{
  "alg": "HS256",
  "typ": "JWT"
}

Payload:
{
  "iat": 1703082000,        // Issued At
  "exp": 1703083800,        // Expiration (15 min après)
  "sub": 1,                 // Subject (User ID)
  "username": "john_doe",
  "email": "john@example.com",
  "roles": ["ROLE_PARENT"]
}

Signature: HMACSHA256(base64(header) + "." + base64(payload), secret_key)
```

### Refresh Token (en BD)
```
{
  "id": 42,
  "user_id": 1,
  "token": "a1b2c3d4e5f6g7h8i9j0k1l2m3n4o5p6...",
  "expires_at": "2026-12-27 14:16:55",
  "issued_at": "2026-11-27 14:16:55",
  "user_agent": "Mozilla/5.0 ...",
  "ip_address": "192.168.1.100",
  "revoked": false,
  "created_at": "2026-11-27 14:16:55"
}
```

---

## 📚 Structure des répertoires créés

```
src/
├── Entity/
│   └── RefreshToken.php              ← Nouvelle
├── Repository/
│   └── RefreshTokenRepository.php     ← Nouvelle
├── Service/
│   ├── JwtTokenService.php            ← Amélioré
│   └── ApiAuthHelper.php              ← Nouvelle
├── Controller/ApiResource/
│   ├── AuthController.php             ← Nouvelle
│   └── MobileApiExampleController.php ← Nouvelle
├── EventListener/
│   └── ApiAuthenticationListener.php  ← Nouvelle
├── Command/
│   └── CleanupTokensCommand.php       ← Nouvelle
└── ...

migrations/
└── Version20261127131850.php          ← Nouvelle

docs/
├── JWT-AUTHENTICATION-SYSTEM.md       ← Nouvelle
├── JWT-TESTING-GUIDE.md              ← Nouvelle
└── FLUTTER-COMPLETE-CODE.md          ← Nouvelle

QUICKSTART-JWT.md                      ← Nouveau
README-JWT-SYSTEM.md                   ← Nouveau
```

---

## ✅ Checklist de validation

- [x] Entity RefreshToken créée et testée
- [x] Repository avec méthodes utiles
- [x] JwtTokenService amélioré et prêt
- [x] AuthController avec 5 endpoints
- [x] ApiAuthenticationListener (middleware)
- [x] Migration BD appliquée
- [x] Documentation complète (3 docs)
- [x] Guide de test (cURL, Postman, Dart)
- [x] Code Flutter complet prêt à intégrer
- [x] Commande de nettoyage tokens
- [x] Helper pour accès user en contrôleur
- [x] Exemples d'endpoints protégés

---

## 🚀 Prochaine étape

**Lire la documentation** → `docs/JWT-AUTHENTICATION-SYSTEM.md`

Ou **Tester immédiatement** → `docs/JWT-TESTING-GUIDE.md`

---

*Généré le 2026-11-27 - Système JWT robuste et sécurisé ✨*
