# 🔐 Système Robuste de Gestion des Tokens JWT

## 📌 Résumé

Vous avez maintenant un système d'authentification **professionnel et sécurisé** pour votre application mobile Symfony + Flutter.

### Le problème résolu

Avant, vous aviez:
```
❌ Tokens expirés brutalement sans mécanisme de refresh
❌ Pas de révocation sécurisée
❌ Pas de suivi des appareils/sessions
❌ Utilisateurs interrompus pendant l'utilisation
```

Maintenant vous avez:
```
✅ Access Token court (15 min) + Refresh Token long (30 jours)
✅ Révocation immédiate en base de données
✅ Suivi IP et User-Agent de chaque session
✅ Rafraîchissement automatique et transparent
✅ Logout complet ou par appareil
```

---

## 🏗️ Architecture implémentée

```
┌─────────────────────────────────────┐
│         FLUTTER APP (Mobile)        │
├─────────────────────────────────────┤
│ • SharedPreferences (tokens local)  │
│ • AuthService (gestion tokens)      │
│ • ApiClient (requêtes HTTP)         │
└──────────────┬──────────────────────┘
               │
               │ HTTPS
               ▼
┌─────────────────────────────────────┐
│      SYMFONY API (Serveur)          │
├─────────────────────────────────────┤
│ AuthController                      │
│ ├─ POST /api/v1/auth/login          │
│ ├─ POST /api/v1/auth/refresh        │
│ ├─ POST /api/v1/auth/logout         │
│ ├─ POST /api/v1/auth/logout-device  │
│ └─ GET  /api/v1/auth/verify         │
└──────────────┬──────────────────────┘
               │
               ▼
┌─────────────────────────────────────┐
│      MySQL Database                 │
├─────────────────────────────────────┤
│ • User (utilisateurs)               │
│ • RefreshToken (tokens révoqués)    │
└─────────────────────────────────────┘
```

---

## 📁 Fichiers créés

### Backend (Symfony)

| Fichier | Description |
|---------|-------------|
| `src/Entity/RefreshToken.php` | Entity pour stocker les refresh tokens |
| `src/Repository/RefreshTokenRepository.php` | Repository avec requêtes utiles |
| `src/Service/JwtTokenService.php` | Service central de gestion des tokens |
| `src/Service/ApiAuthHelper.php` | Helper pour accéder à l'utilisateur authentifié |
| `src/Controller/ApiResource/AuthController.php` | Endpoints d'authentification API |
| `src/Controller/ApiResource/MobileApiExampleController.php` | Exemples d'endpoints protégés |
| `src/EventListener/ApiAuthenticationListener.php` | Middleware d'authentification |
| `src/Command/CleanupTokensCommand.php` | Commande de nettoyage des tokens expirés |
| `migrations/Version20261127131850.php` | Migration de la table refresh_token |

### Documentation

| Fichier | Description |
|---------|-------------|
| `docs/JWT-AUTHENTICATION-SYSTEM.md` | Documentation complète du système |
| `docs/JWT-TESTING-GUIDE.md` | Guide de test avec cURL, Postman, Dart |

---

## 🚀 Démarrage rapide

### 1. Vérifier que la migration est appliquée

```bash
php bin/console doctrine:migrations:status
```

Devrait montrer la migration `Version20261127131850` comme exécutée.

### 2. Créer un utilisateur de test

```bash
php bin/console symfony:users:create testuser password@123
```

Ou via l'interface Symfony.

### 3. Tester un endpoint

```bash
# 1. Login
curl -X POST http://localhost:8000/api/v1/auth/login \
  -H "Content-Type: application/json" \
  -d '{"username":"testuser","password":"password@123"}'

# 2. Copier l'accessToken et l'utiliser
curl -X GET http://localhost:8000/api/v1/mobile/user/profile \
  -H "Authorization: Bearer <accessToken>"
```

---

## 🔧 Configuration

### Variables d'environnement (.env)

```env
# JWT
JWT_SECRET_KEY=9ed815c6b427d12f48f16df29c63c18e
JWT_ALGO=HS256

# IMPORTANT: Changer la clé secrète en production!
# Générer une nouvelle clé:
# php -r 'echo bin2hex(random_bytes(32));'
```

### Services (config/services.yaml)

Le service `JwtTokenService` est déjà configuré et injecte les dépendances.

---

## 📱 Implémentation Flutter

### 1. Installation des dépendances

```yaml
dependencies:
  shared_preferences: ^2.0.0
  http: ^1.1.0
  jwt_decoder: ^2.0.1
```

### 2. Créer AuthService

Voir la documentation complète: [docs/JWT-AUTHENTICATION-SYSTEM.md](JWT-AUTHENTICATION-SYSTEM.md#-implémentation-flutter)

### 3. Utiliser dans les requêtes

```dart
final apiClient = ApiClient(authService);
final messages = await apiClient.getParentMessages(1);
```

---

## 🔐 Points de sécurité clés

### ✅ Ce qui est sécurisé

| Aspect | Protection |
|--------|-----------|
| **Access Token** | JWT signé, 15 min, sans état |
| **Refresh Token** | Stocké en BD, peut être révoqué |
| **Sessions** | IP et User-Agent trackés |
| **Logout** | Revocation immédiate en BD |
| **Utilisateurs** | Vérification du statut (enabled/disabled) |

### ⚠️ Recommandations production

```plaintext
1. ✓ HTTPS OBLIGATOIRE
   - Les tokens ne transitent JAMAIS en HTTP clair

2. ✓ Clé secrète robuste
   - Minimum 32 caractères aléatoires
   - Changer en production
   - Générer: php -r 'echo bin2hex(random_bytes(32));'

3. ✓ Stockage mobile sécurisé
   - iOS: Keychain
   - Android: EncryptedSharedPreferences
   - Voir: pub.dev/packages/secure_storage

4. ✓ Nettoyage régulier
   - Ajouter en CRON: php bin/console app:cleanup:tokens
   - Exemple: 0 3 * * * (tous les jours à 3h)

5. ✓ Monitoring/Logging
   - Logger les logins échoués
   - Alerter sur IP/User-Agent suspects
   - Rate limiting sur /auth/login

6. ✓ Rotation optionnelle
   - Générer un nouveau Refresh Token à chaque refresh
   - Augmente la sécurité mais complexité
```

---

## 📊 Base de données

### Table `refresh_token`

```sql
CREATE TABLE refresh_token (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    token LONGTEXT NOT NULL,          -- Token value
    expires_at DATETIME NOT NULL,     -- Quand expire
    issued_at DATETIME NOT NULL,      -- Quand créé
    user_agent VARCHAR(255),          -- Infos appareil
    ip_address VARCHAR(45),           -- IP user
    revoked BOOLEAN DEFAULT FALSE,    -- Révoqué?
    created_at DATETIME,
    updated_at DATETIME,
    FOREIGN KEY (user_id) REFERENCES user(id) ON DELETE CASCADE
);

-- Index pour les requêtes fréquentes
CREATE INDEX idx_token ON refresh_token(token);
CREATE INDEX idx_user_valid ON refresh_token(user_id, revoked, expires_at);
```

---

## 🧪 Tests

Voir: [docs/JWT-TESTING-GUIDE.md](JWT-TESTING-GUIDE.md)

Résumé des endpoints à tester:

| Endpoint | Methode | Protégé | Teste |
|----------|---------|---------|-------|
| `/api/v1/auth/login` | POST | ❌ | Authentification |
| `/api/v1/auth/refresh` | POST | ❌ | Refresh token |
| `/api/v1/auth/logout` | POST | ✅ | Révocation complète |
| `/api/v1/auth/logout-device` | POST | ❌ | Révocation partielle |
| `/api/v1/auth/verify` | GET/POST | ❌ | Vérification |
| `/api/v1/mobile/user/profile` | GET | ✅ | Exemple protégé |
| `/api/v1/mobile/user/is-admin` | GET | ✅ | Exemple protégé |

---

## 💡 Utilisation dans les contrôleurs

### Accéder à l'utilisateur authentifié

```php
use App\Service\ApiAuthHelper;

public function myAction(Request $request): JsonResponse
{
    $user = ApiAuthHelper::getAuthenticatedUser($request);
    
    if (!$user) {
        return $this->json(['error' => 'Unauthorized'], 401);
    }

    return $this->json(['data' => $user->getUsername()]);
}
```

### Vérifier un rôle

```php
if (!ApiAuthHelper::hasRole($request, 'ROLE_ADMIN')) {
    return $this->json(['error' => 'Forbidden'], 403);
}
```

---

## 🚀 Prochaines étapes

1. **Générer une meilleure clé secrète en production**
   ```bash
   php -r 'echo bin2hex(random_bytes(32));'
   ```

2. **Implémenter CORS si nécessaire**
   ```bash
   composer require nelmio/cors-bundle
   ```

3. **Ajouter rate limiting sur login**
   ```bash
   composer require symfony/rate-limiter
   ```

4. **Implémenter 2FA (optionnel)**
   - Google Authenticator
   - SMS/Email verification

5. **Monitoring et alertes**
   - Connexions inhabituelles
   - Tentatives échouées
   - Tokens révoqués

6. **Configuration CRON pour nettoyage**
   ```bash
   0 3 * * * cd /path/to/project && php bin/console app:cleanup:tokens
   ```

---

## 📚 Documentation connexe

- [Documentation JWT complète](JWT-AUTHENTICATION-SYSTEM.md)
- [Guide de test détaillé](JWT-TESTING-GUIDE.md)
- [Implémentation Flutter](JWT-AUTHENTICATION-SYSTEM.md#-implémentation-flutter)

---

## ✨ Résultat final

```
AVANT                          │  APRÈS
───────────────────────────────┼──────────────────────────────
Token expiré après 30 min     │  Rafraîchissement automatique
Utilisateur perdrait accès    │  Transparence totale (15 min)
                               │
Pas de révocation possible    │  Logout = révocation immédiate
                               │
Pas de session tracking       │  IP et User-Agent trackés
                               │
Pas de logout par device      │  Déconnecter UN seul device
                               │
Risque de vol de token        │  Tokens revocables en 1 click
                               │
```

---

## 🎉 Bravo!

Vous avez maintenant un système d'authentification **production-ready** et sécurisé!

**Prochaine action:** Consulter [docs/JWT-TESTING-GUIDE.md](JWT-TESTING-GUIDE.md) pour tester chaque endpoint.

---

*Généré le 2026-11-27 - Système JWT robuste et sécurisé*
