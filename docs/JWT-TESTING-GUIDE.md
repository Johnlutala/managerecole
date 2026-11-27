# Guide de Test - Système d'Authentification JWT

## 🧪 Test avec cURL

### 1. Login

```bash
# Remplacer USERNAME et PASSWORD par des identifiants réels
curl -X POST http://localhost:8000/api/v1/auth/login \
  -H "Content-Type: application/json" \
  -d '{
    "username": "john_doe",
    "password": "password123"
  }'
```

**Réponse attendue:**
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

**Enregistrez les tokens pour les tests suivants:**
```bash
export ACCESS_TOKEN="eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9..."
export REFRESH_TOKEN="a1b2c3d4e5f6g7h8i9j0k1l2m3n4o5p6"
```

---

### 2. Accéder à un endpoint protégé

```bash
# Utiliser l'ACCESS_TOKEN
curl -X GET http://localhost:8000/api/v1/mobile/user/profile \
  -H "Authorization: Bearer $ACCESS_TOKEN"
```

**Réponse attendue:**
```json
{
  "success": true,
  "data": {
    "id": 1,
    "username": "john_doe",
    "email": "john@example.com",
    "firstname": "John",
    "lastname": "Doe",
    "roles": ["ROLE_PARENT"],
    "enabled": true
  }
}
```

---

### 3. Tester sans token (doit échouer)

```bash
# Sans token
curl -X GET http://localhost:8000/api/v1/mobile/user/profile
```

**Réponse attendue (401):**
```json
{
  "error": "Access token is required",
  "code": "MISSING_ACCESS_TOKEN"
}
```

---

### 4. Rafraîchir le token

```bash
# Utiliser le REFRESH_TOKEN
curl -X POST http://localhost:8000/api/v1/auth/refresh \
  -H "Content-Type: application/json" \
  -d "{
    \"refreshToken\": \"$REFRESH_TOKEN\"
  }"
```

**Réponse attendue:**
```json
{
  "success": true,
  "data": {
    "accessToken": "eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9...",
    "refreshToken": "a1b2c3d4e5f6g7h8i9j0k1l2m3n4o5p6",
    "expiresIn": 900,
    "tokenType": "Bearer"
  }
}
```

---

### 5. Vérifier un token

```bash
# Vérifier si le token est valide
curl -X GET http://localhost:8000/api/v1/auth/verify \
  -H "Authorization: Bearer $ACCESS_TOKEN"
```

**Réponse attendue:**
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

---

### 6. Logout

```bash
# Révoquer tous les tokens
curl -X POST http://localhost:8000/api/v1/auth/logout \
  -H "Authorization: Bearer $ACCESS_TOKEN"
```

**Réponse attendue:**
```json
{
  "success": true,
  "message": "Logged out successfully"
}
```

---

### 7. Essayer d'accéder après logout (doit échouer)

```bash
# Avec l'ancien token
curl -X GET http://localhost:8000/api/v1/mobile/user/profile \
  -H "Authorization: Bearer $ACCESS_TOKEN"
```

**Réponse attendue (401):**
```json
{
  "error": "Token expiré",
  "code": "INVALID_TOKEN"
}
```

---

## 🧪 Test avec Postman

### 1. Créer une collection

1. Créer une nouvelle collection "API Gestionécole"
2. Ajouter une variable de collection: `base_url` = `http://localhost:8000`
3. Ajouter une variable: `accessToken` = (vide)
4. Ajouter une variable: `refreshToken` = (vide)

### 2. Créer les requêtes

#### Request 1: Login
```
POST {{base_url}}/api/v1/auth/login
Content-Type: application/json

{
  "username": "john_doe",
  "password": "password123"
}
```

**Script Post-request (onglet "Tests"):**
```javascript
var jsonData = pm.response.json();
pm.collectionVariables.set("accessToken", jsonData.data.tokens.accessToken);
pm.collectionVariables.set("refreshToken", jsonData.data.tokens.refreshToken);
```

#### Request 2: Get Profile
```
GET {{base_url}}/api/v1/mobile/user/profile
Authorization: Bearer {{accessToken}}
```

#### Request 3: Refresh Token
```
POST {{base_url}}/api/v1/auth/refresh
Content-Type: application/json

{
  "refreshToken": "{{refreshToken}}"
}
```

**Script Post-request:**
```javascript
var jsonData = pm.response.json();
pm.collectionVariables.set("accessToken", jsonData.data.accessToken);
```

#### Request 4: Logout
```
POST {{base_url}}/api/v1/auth/logout
Authorization: Bearer {{accessToken}}
```

---

## 🧪 Test avec Insomnia

Même flux que Postman, les requêtes sont identiques.

---

## 🧪 Test avec Dart/Flutter

### Code de test simple

```dart
import 'package:http/http.dart' as http;
import 'dart:convert';

void main() async {
  const baseUrl = 'http://localhost:8000';

  // 1. Login
  print('=== TEST 1: LOGIN ===');
  var loginResponse = await http.post(
    Uri.parse('$baseUrl/api/v1/auth/login'),
    headers: {'Content-Type': 'application/json'},
    body: jsonEncode({
      'username': 'john_doe',
      'password': 'password123',
    }),
  );

  print('Status: ${loginResponse.statusCode}');
  var loginData = jsonDecode(loginResponse.body);
  var accessToken = loginData['data']['tokens']['accessToken'];
  var refreshToken = loginData['data']['tokens']['refreshToken'];
  print('Access Token: $accessToken');
  print('Refresh Token: $refreshToken');

  // 2. Test endpoint protégé
  print('\n=== TEST 2: GET PROFILE ===');
  var profileResponse = await http.get(
    Uri.parse('$baseUrl/api/v1/mobile/user/profile'),
    headers: {
      'Authorization': 'Bearer $accessToken',
    },
  );

  print('Status: ${profileResponse.statusCode}');
  print('Body: ${profileResponse.body}');

  // 3. Refresh token
  print('\n=== TEST 3: REFRESH TOKEN ===');
  var refreshResponse = await http.post(
    Uri.parse('$baseUrl/api/v1/auth/refresh'),
    headers: {'Content-Type': 'application/json'},
    body: jsonEncode({
      'refreshToken': refreshToken,
    }),
  );

  print('Status: ${refreshResponse.statusCode}');
  var newAccessToken = jsonDecode(refreshResponse.body)['data']['accessToken'];
  print('New Access Token: $newAccessToken');

  // 4. Logout
  print('\n=== TEST 4: LOGOUT ===');
  var logoutResponse = await http.post(
    Uri.parse('$baseUrl/api/v1/auth/logout'),
    headers: {
      'Authorization': 'Bearer $newAccessToken',
    },
  );

  print('Status: ${logoutResponse.statusCode}');
  print('Body: ${logoutResponse.body}');

  // 5. Essayer d'accéder après logout
  print('\n=== TEST 5: ACCESS AFTER LOGOUT (should fail) ===');
  var afterLogoutResponse = await http.get(
    Uri.parse('$baseUrl/api/v1/mobile/user/profile'),
    headers: {
      'Authorization': 'Bearer $newAccessToken',
    },
  );

  print('Status: ${afterLogoutResponse.statusCode}');
  print('Body: ${afterLogoutResponse.body}');
}
```

**Exécuter:**
```bash
dart test_api.dart
```

---

## 🔍 Vérifier en base de données

```sql
-- Voir tous les refresh tokens actifs
SELECT id, user_id, token, expires_at, revoked, created_at
FROM refresh_token
WHERE revoked = false AND deleted = false
ORDER BY created_at DESC;

-- Voir les tokens d'un utilisateur spécifique
SELECT * FROM refresh_token
WHERE user_id = 1
ORDER BY created_at DESC;

-- Voir les tokens expirés (nettoyage nécessaire)
SELECT COUNT(*) as expired_count
FROM refresh_token
WHERE expires_at < NOW();
```

---

## ⚙️ Nettoyage des tokens expirés

```bash
# Exécuter la commande de nettoyage
php bin/console app:cleanup:tokens

# Vérifier le résultat
# Output: Successfully deleted 42 expired tokens
```

---

## 📊 Vérifier les logs

```bash
# Voir les logs du conteneur
docker compose logs -f web

# Ou directement dans les fichiers
tail -f var/log/dev.log
```

---

## ✅ Checklist de test

- [ ] Login avec identifiants valides ✓
- [ ] Login avec identifiants invalides (401) ✓
- [ ] Accès endpoint protégé avec token ✓
- [ ] Accès endpoint protégé sans token (401) ✓
- [ ] Refresh token valide ✓
- [ ] Refresh token invalide (401) ✓
- [ ] Verify token valide ✓
- [ ] Verify token expiré (401) ✓
- [ ] Logout révoque tous les tokens ✓
- [ ] Accès après logout échoue (401) ✓
- [ ] Base de données updated correctement ✓
- [ ] Nettoyage des tokens expirés fonctionne ✓

---

## 🐛 Dépannage

### Erreur: "Cannot autowire service"
**Solution:** Vérifier que tous les services sont correctement enregistrés en `services.yaml`

### Token expiré immédiatement
**Cause:** JWT_SECRET_KEY invalide ou différente
**Solution:** Vérifier `.env` vs `.env.local`

### CORS bloquer les requêtes
**Solution:** Ajouter en `config/bundles.php`:
```php
'Nelmio\CorsBundle\NelmioCorsBundle' => ['all' => true],
```

Et configurer `config/packages/nelmio_cors.yaml`

### Tokens non révoqués après logout
**Solution:** Vérifier que `RefreshToken` entity a bien la migration appliquée

---

Généré le 2026-11-27
