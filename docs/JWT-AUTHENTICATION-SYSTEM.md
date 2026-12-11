# Système Robuste de Gestion des Tokens JWT - Documentation

## 📋 Vue d'ensemble

Ce système implémente un mécanisme d'authentification **sécurisé et robuste** pour votre application mobile Flutter + Symfony.

### Caractéristiques principales

✅ **Access Token + Refresh Token** - Séparation des responsabilités
✅ **Session persistante** - Access Token : 15 minutes, renouvelé automatiquement ; Refresh Token : sans expiration
✅ **Révocation par appareil** - La déconnexion révoque la session correspondante
✅ **Stockage** - Refresh tokens enregistrés en base de données
✅ **IP & User-Agent** - Métadonnées enregistrées, sans contrôle strict
✅ **Nettoyage automatique** - Suppression des tokens expirés
✅ **Endpoints protégés** - Middleware d'authentification API

---

## 🔐 Architecture du système

### 1. Access Token (Courte durée)
- **Durée de vie** : 15 minutes (900 secondes)
- **Contenu** : ID utilisateur, username, email, rôles
- **Format** : JWT signé avec HS256
- **Utilisation** : Chaque requête API
- **Avantage** : Si compromis, dégâts limités

### 2. Refresh Token (Longue durée)
- **Durée de vie** : sans expiration pour les nouvelles sessions, jusqu'à révocation
- **Stockage** : Base de données (table `refresh_token`)
- **Contenu** : Référence utilisateur + metadonnées
- **Avantage** : Peut être révoqué instantanément, ainsi que les nouveaux access tokens liés à la session
- **Sécurité** : Non exposé à chaque requête

### 3. Fluxe d'authentification

```
┌─────────────┐
│   FLUTTER   │
└──────┬──────┘
       │ 1. Login (username + password)
       ▼
┌─────────────────────────────────────┐
│  POST /api/v1/auth/login            │
│  {username, password}               │
└──────┬──────────────────────────────┘
       │
       │ 2. Génération des tokens
       ▼
┌─────────────────────────────────────┐
│  Response                           │
│  {                                  │
│    accessToken: JWT (15 min)        │
│    refreshToken: SHA256             │
│    expiresIn: 900                   │
│  }                                  │
└──────┬──────────────────────────────┘
       │ 3. Stockage local
       ▼
┌──────────────────────────────────────┐
│  Flutter SharedPreferences           │
│  - accessToken                       │
│  - refreshToken                      │
└──────────────────────────────────────┘
       │
       │ 4a. Après expiration de l'access token (réponse 401)
       │    POST /api/v1/auth/refresh
       │    {refreshToken}
       │                        
       │ 4b. Ou logout
       │    POST /api/v1/auth/logout-device
       │    {refreshToken}
       ▼
       ✓ Accès API sécurisé
```

---

## 🚀 Endpoints API

Les anciennes sessions avec un refresh token déjà expiré nécessitent une nouvelle
connexion. Les anciens access tokens sans référence de session restent valides
jusqu'à leur expiration, au maximum 15 minutes après leur émission. Les exemples
Flutter historiques ci-dessous ne remplacent pas le code de l'application mobile.

### 1. POST `/api/v1/auth/login`

**Description** : Authentifier un utilisateur

**Request** :
```json
{
  "username": "john_doe",
  "password": "SecurePassword123"
}
```

**Success Response (200)** :
```json
{
  "success": true,
  "data": {
    "user": {
      "id": 1,
      "username": "john_doe",
      "email": "john@example.com",
      "firstname": "John",
      "lastname": "Doe",
      "roles": ["ROLE_PARENT"]
    },
    "tokens": {
      "accessToken": "eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9...",
      "refreshToken": "a1b2c3d4e5f6g7h8i9j0k1l2m3n4o5p6",
      "expiresIn": 900,
      "tokenType": "Bearer"
    }
  }
}
```

**Error Response (401)** :
```json
{
  "error": "Invalid credentials",
  "code": "INVALID_CREDENTIALS"
}
```

---

### 2. POST `/api/v1/auth/refresh`

**Description** : Obtenir un nouvel Access Token

**Request** :
```json
{
  "refreshToken": "a1b2c3d4e5f6g7h8i9j0k1l2m3n4o5p6"
}
```

**Success Response (200)** :
```json
{
  "code": "0",
  "message": "Succès",
  "data": {
    "tokens": {
      "accessToken": "eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9...",
      "refreshToken": "a1b2c3d4e5f6g7h8i9j0k1l2m3n4o5p6",
      "expiresIn": 900,
      "tokenType": "Bearer"
    },
    "user": {}
  }
}
```

**Error Response (401)** :
```json
{
  "message": "Refresh token invalide ou expiré.",
  "code": "1",
  "errors": []
}
```

---

### 3. POST `/api/v1/auth/logout`

**Description** : Révoquer le refresh token fourni avec un access token valide.
L'application mobile utilise plutôt `/logout-device`, qui fonctionne aussi
lorsque l'access token a expiré.

**Request Headers** :
```
Authorization: Bearer <accessToken>
```

**Request** : `{"refreshToken": "<refreshToken>"}`

**Success Response (200)** :
```json
{
  "code": "0",
  "message": "Succès",
  "data": []
}
```

---

### 4. POST `/api/v1/auth/logout-device`

**Description** : Révoquer un token spécifique (déconnecter un seul appareil)

**Request** :
```json
{
  "refreshToken": "a1b2c3d4e5f6g7h8i9j0k1l2m3n4o5p6"
}
```

**Success Response (200)** :
```json
{
  "success": true,
  "message": "Device logged out successfully"
}
```

---

### 5. GET/POST `/api/v1/auth/verify`

**Description** : Vérifier si un Access Token est valide

**Request Headers** :
```
Authorization: Bearer <accessToken>
```

**Success Response (200)** :
```json
{
  "valid": true,
  "user": {
    "id": 1,
    "username": "john_doe",
    "email": "john@example.com",
    "roles": ["ROLE_PARENT"]
  },
  "expiresAt": 1703086200
}
```

**Error Response (401)** :
```json
{
  "valid": false,
  "error": "Token expiré",
  "code": "INVALID_TOKEN"
}
```

---

## 📱 Implémentation Flutter

### Configuration

Ajoutez à `pubspec.yaml` :
```yaml
dependencies:
  shared_preferences: ^2.0.0
  http: ^1.1.0
  jwt_decoder: ^2.0.1
```

### Service d'authentification

```dart
import 'package:shared_preferences/shared_preferences.dart';
import 'package:http/http.dart' as http;
import 'dart:convert';
import 'package:jwt_decoder/jwt_decoder.dart';

class AuthService {
  static const String _baseUrl = 'https://ecoles.cloud-cd.com/api/v1/auth';
  static const String _accessTokenKey = 'access_token';
  static const String _refreshTokenKey = 'refresh_token';
  static const String _expirationKey = 'token_expiration';

  late SharedPreferences _prefs;

  AuthService() {
    _init();
  }

  Future<void> _init() async {
    _prefs = await SharedPreferences.getInstance();
  }

  /// Login - Obtenir la paire de tokens
  Future<Map<String, dynamic>> login(String username, String password) async {
    try {
      final response = await http.post(
        Uri.parse('$_baseUrl/login'),
        headers: {'Content-Type': 'application/json'},
        body: jsonEncode({
          'username': username,
          'password': password,
        }),
      );

      if (response.statusCode == 200) {
        final data = jsonDecode(response.body);
        final tokens = data['data']['tokens'];

        // Stocker les tokens
        await _saveTokens(
          tokens['accessToken'],
          tokens['refreshToken'],
          tokens['expiresIn'],
        );

        return {'success': true, 'user': data['data']['user']};
      } else {
        final error = jsonDecode(response.body);
        return {
          'success': false,
          'error': error['error'],
          'code': error['code']
        };
      }
    } catch (e) {
      return {'success': false, 'error': e.toString()};
    }
  }

  /// Sauvegarder les tokens localement
  Future<void> _saveTokens(
    String accessToken,
    String refreshToken,
    int expiresIn,
  ) async {
    await _prefs.setString(_accessTokenKey, accessToken);
    await _prefs.setString(_refreshTokenKey, refreshToken);
    
    final expiration = DateTime.now().add(Duration(seconds: expiresIn));
    await _prefs.setInt(_expirationKey, expiration.millisecondsSinceEpoch);
  }

  /// Obtenir l'Access Token stocké
  String? getAccessToken() {
    return _prefs.getString(_accessTokenKey);
  }

  /// Obtenir le Refresh Token stocké
  String? getRefreshToken() {
    return _prefs.getString(_refreshTokenKey);
  }

  /// Vérifier si le token est expiré
  bool isAccessTokenExpired() {
    final expirationMs = _prefs.getInt(_expirationKey);
    if (expirationMs == null) return true;

    final expiration = DateTime.fromMillisecondsSinceEpoch(expirationMs);
    // Rafraîchir 60 secondes avant l'expiration
    return DateTime.now().isAfter(expiration.subtract(Duration(seconds: 60)));
  }

  /// Rafraîchir automatiquement l'Access Token
  Future<bool> refreshAccessToken() async {
    final refreshToken = getRefreshToken();
    
    if (refreshToken == null) return false;

    try {
      final response = await http.post(
        Uri.parse('$_baseUrl/refresh'),
        headers: {'Content-Type': 'application/json'},
        body: jsonEncode({'refreshToken': refreshToken}),
      );

      if (response.statusCode == 200) {
        final data = jsonDecode(response.body);
        final tokens = data['data'];

        // Mettre à jour les tokens
        await _saveTokens(
          tokens['accessToken'],
          tokens['refreshToken'],
          tokens['expiresIn'],
        );

        return true;
      } else {
        // Le refresh token n'est plus valide
        await logout();
        return false;
      }
    } catch (e) {
      print('Error refreshing token: $e');
      return false;
    }
  }

  /// Logout - Révoquer tous les tokens
  Future<bool> logout() async {
    final accessToken = getAccessToken();

    if (accessToken != null) {
      try {
        await http.post(
          Uri.parse('$_baseUrl/logout'),
          headers: {
            'Content-Type': 'application/json',
            'Authorization': 'Bearer $accessToken',
          },
        );
      } catch (e) {
        print('Error during logout: $e');
      }
    }

    // Supprimer les tokens locaux
    await _prefs.remove(_accessTokenKey);
    await _prefs.remove(_refreshTokenKey);
    await _prefs.remove(_expirationKey);

    return true;
  }

  /// Vérifie l'authentification et rafraîchit si nécessaire
  Future<String?> getValidAccessToken() async {
    if (isAccessTokenExpired()) {
      final refreshed = await refreshAccessToken();
      if (!refreshed) return null;
    }

    return getAccessToken();
  }

  /// Vérifie si l'utilisateur est authentifié
  bool isAuthenticated() {
    final token = getAccessToken();
    return token != null && !isAccessTokenExpired();
  }
}
```

### Utilisation dans les requêtes HTTP

```dart
class ApiClient {
  final AuthService _authService;
  static const String _baseUrl = 'https://ecoles.cloud-cd.com/api';

  ApiClient(this._authService);

  /// Faire une requête GET authentifiée
  Future<http.Response> get(String endpoint) async {
    final token = await _authService.getValidAccessToken();

    if (token == null) {
      throw Exception('Not authenticated');
    }

    return http.get(
      Uri.parse('$_baseUrl$endpoint'),
      headers: {
        'Authorization': 'Bearer $token',
        'Content-Type': 'application/json',
      },
    );
  }

  /// Faire une requête POST authentifiée
  Future<http.Response> post(
    String endpoint, {
    Map<String, dynamic>? body,
  }) async {
    final token = await _authService.getValidAccessToken();

    if (token == null) {
      throw Exception('Not authenticated');
    }

    return http.post(
      Uri.parse('$_baseUrl$endpoint'),
      headers: {
        'Authorization': 'Bearer $token',
        'Content-Type': 'application/json',
      },
      body: body != null ? jsonEncode(body) : null,
    );
  }

  // Faire une requête pour obtenir les messages d'un parent
  Future<List<dynamic>> getParentMessages(int parentId) async {
    try {
      final response = await get('/v1/mobile/parent/messages/$parentId');

      if (response.statusCode == 200) {
        return jsonDecode(response.body);
      } else if (response.statusCode == 401) {
        // Token expiré, essayer un refresh
        final newToken = await _authService.refreshAccessToken();
        if (newToken) {
          return getParentMessages(parentId); // Retry
        } else {
          throw Exception('Authentication failed');
        }
      } else {
        throw Exception('Failed to load messages');
      }
    } catch (e) {
      print('Error: $e');
      rethrow;
    }
  }
}
```

---

## 🛡️ Sécurité et Bonnes Pratiques

### ✅ Ce que vous protégez

1. **Tokens expirés** - Validation stricte de l'expiration
2. **Tokens révoqués** - Revocation en base de données
3. **Tokens non signés** - Vérification de signature JWT
4. **Utilisateurs désactivés** - Vérification du statut
5. **IP spoofing** - Tracking optionnel (User-Agent, IP)

### ⚠️ Recommandations

```plaintext
1. HTTPS OBLIGATOIRE
   - Tous les tokens transitent en HTTPS
   - Certificats valides et à jour

2. Stockage Flutter (Mobile)
   - Utiliser SharedPreferences (chiffré sur iOS/Android)
   - Ne JAMAIS stocker en plain text
   - Supprimer lors du logout

3. Rotation des tokens (Optionnel)
   - Générer un nouveau Refresh Token à chaque refresh
   - Augmente la sécurité mais complexité accrue

4. Nettoyage régulier
   - Commander: php bin/console app:cleanup:tokens
   - Supprime les tokens expirés
   - À ajouter en CRON

5. Monitoring
   - Logger les tentatives échouées
   - Alerter sur IP/User-Agent suspects
   - Limiter les tentatives de login (rate limiting)

6. Révocation globale
   - Logout déconnecte TOUS les appareils
   - Logout Device déconnecte UN SEUL appareil
```

---

## 🔧 Configuration

### Variables d'environnement (.env)

```env
# JWT Configuration
JWT_SECRET_KEY=9ed815c6b427d12f48f16df29c63c18e
JWT_ALGO=HS256

# Access Token: 15 minutes
# Refresh Token: sans expiration pour les nouvelles sessions
```

### Configuration Symfony (config/routes.yaml)

L'API est automatiquement disponible à `/api/v1/auth/*`

---

## 📊 Schéma Base de Données

### Table `refresh_token`

```sql
CREATE TABLE refresh_token (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    token LONGTEXT NOT NULL,
    expires_at DATETIME NULL,
    issued_at DATETIME NOT NULL,
    user_agent VARCHAR(255),
    ip_address VARCHAR(45),
    revoked BOOLEAN DEFAULT FALSE,
    created_at DATETIME,
    updated_at DATETIME,
    FOREIGN KEY (user_id) REFERENCES user(id) ON DELETE CASCADE
);
```

---

## 🧪 Test avec Postman/cURL

### 1. Login

```bash
curl -X POST https://ecoles.cloud-cd.com/api/v1/auth/login \
  -H "Content-Type: application/json" \
  -d '{
    "username": "john_doe",
    "password": "SecurePassword123"
  }'
```

### 2. Utiliser l'Access Token

```bash
curl -X GET https://ecoles.cloud-cd.com/api/v1/mobile/parent/messages/1 \
  -H "Authorization: Bearer <accessToken>"
```

### 3. Rafraîchir le token

```bash
curl -X POST https://ecoles.cloud-cd.com/api/v1/auth/refresh \
  -H "Content-Type: application/json" \
  -d '{
    "refreshToken": "<refreshToken>"
  }'
```

### 4. Logout

```bash
curl -X POST https://ecoles.cloud-cd.com/api/v1/auth/logout-device \
  -H "Content-Type: application/json" \
  -d '{"refreshToken":"<refreshToken>"}'
```

---

## 🚦 Fluxe d'exécution complet

```
1. PREMIÈRE CONNEXION
   ├─ Utilisateur entre ses identifiants
   ├─ POST /api/v1/auth/login
   ├─ Reçoit (accessToken, refreshToken)
   └─ Stockage local dans SharedPreferences

2. UTILISATION NORMALE (< 15 min)
   ├─ Flutter inclut accessToken dans les requêtes
   ├─ Middleware valide le token
   ├─ Accès à l'API sans problème
   └─ Token reste valide

3. ACCESS TOKEN EXPIRÉ
   ├─ Middleware rejette le token (401)
   ├─ Flutter déclenche automatic refresh
   ├─ Si refresh réussit → retenter requête
   └─ Si refresh échoue → afficher une erreur sans effacer la session locale

4. LOGOUT
   ├─ Utilisateur appuie sur "Déconnexion"
   ├─ POST /api/v1/auth/logout-device {refreshToken}
   ├─ Révocation de la session de cet appareil en base de données
   ├─ Suppression locale des tokens
   └─ Redirection vers login

   Les autres appareils restent connectés.
```

---

## 📈 Performance et Scalabilité

### Points forts

✅ Access tokens signés (JWT)
✅ Sessions en BD (révocation immédiate des nouveaux access tokens)
✅ Très scalable horizontalement
✅ Fonctionne avec load balancer

### Optimisations possibles

- Cache Redis pour les tokens révoqués
- Nettoyage asynchrone des tokens expirés
- Rotation active du Refresh Token
- 2FA optionnel

---

## 🐛 Dépannage

### "Token expiré"

```
Raison: Le token a dépassé 15 minutes
Solution:
  1. Utiliser POST /api/v1/auth/refresh
  2. Flutter devrait faire ça automatiquement
```

### "Token invalide"

```
Raison: Signature JWT incorrecte
Solutions:
  1. Vérifier JWT_SECRET_KEY en .env
  2. Vérifier que le token n'a pas été modifié
  3. Se reconnecter
```

### "Utilisateur non trouvé"

```
Raison: L'utilisateur n'existe plus ou est désactivé
Solution:
  1. Logout immédiat
  2. Redirection vers login
```

---

## ✨ Prochaines étapes

1. ✅ Générer une clé secrète plus robuste
2. ✅ Implémenter 2FA (optionnel)
3. ✅ Rate limiting sur login
4. ✅ Logging des authentifications
5. ✅ Nettoyage CRON des tokens
6. ✅ Support CORS pour mobile

---

Generated on 2026-11-27 - Système d'authentification JWT robuste
