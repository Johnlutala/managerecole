# Exemple complet d'intégration Flutter

Ce fichier contient le code complet prêt à copier-coller pour votre application Flutter.

## 📦 pubspec.yaml

```yaml
dependencies:
  flutter:
    sdk: flutter
  shared_preferences: ^2.0.0
  http: ^1.1.0
  jwt_decoder: ^2.0.1

dev_dependencies:
  flutter_test:
    sdk: flutter
```

---

## 🔐 lib/services/auth_service.dart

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

  /// Login - Authentifier l'utilisateur
  Future<Map<String, dynamic>> login(String username, String password) async {
    try {
      final response = await http.post(
        Uri.parse('$_baseUrl/login'),
        headers: {'Content-Type': 'application/json'},
        body: jsonEncode({
          'username': username,
          'password': password,
        }),
      ).timeout(
        Duration(seconds: 30),
        onTimeout: () => throw Exception('Connexion timeout'),
      );

      if (response.statusCode == 200) {
        final data = jsonDecode(response.body);
        final tokens = data['data']['tokens'];

        // Sauvegarder les tokens
        await _saveTokens(
          tokens['accessToken'],
          tokens['refreshToken'],
          tokens['expiresIn'],
        );

        return {
          'success': true,
          'user': data['data']['user'],
          'message': 'Connecté avec succès'
        };
      } else {
        final error = jsonDecode(response.body);
        return {
          'success': false,
          'error': error['error'] ?? 'Erreur lors de la connexion',
          'code': error['code']
        };
      }
    } catch (e) {
      return {
        'success': false,
        'error': 'Erreur réseau: ${e.toString()}',
        'code': 'NETWORK_ERROR'
      };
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

  /// Obtenir l'Access Token
  String? getAccessToken() {
    return _prefs.getString(_accessTokenKey);
  }

  /// Obtenir le Refresh Token
  String? getRefreshToken() {
    return _prefs.getString(_refreshTokenKey);
  }

  /// Vérifier si l'Access Token est expiré
  bool isAccessTokenExpired() {
    final expirationMs = _prefs.getInt(_expirationKey);
    if (expirationMs == null) return true;

    final expiration = DateTime.fromMillisecondsSinceEpoch(expirationMs);
    
    // Rafraîchir 60 secondes avant l'expiration réelle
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
      ).timeout(
        Duration(seconds: 10),
        onTimeout: () => throw Exception('Refresh timeout'),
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

        print('✓ Token rafraîchi');
        return true;
      } else {
        // Refresh token n'est plus valide
        print('✗ Refresh échoué, logout');
        await logout();
        return false;
      }
    } catch (e) {
      print('✗ Erreur refresh: $e');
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
        ).timeout(Duration(seconds: 10));
      } catch (e) {
        print('⚠ Erreur lors du logout serveur: $e');
        // Continuer même si le serveur échoue
      }
    }

    // Supprimer les tokens locaux
    await _prefs.remove(_accessTokenKey);
    await _prefs.remove(_refreshTokenKey);
    await _prefs.remove(_expirationKey);

    print('✓ Déconnecté');
    return true;
  }

  /// Obtenir un Access Token valide (rafraîchir si nécessaire)
  Future<String?> getValidAccessToken() async {
    if (isAccessTokenExpired()) {
      final refreshed = await refreshAccessToken();
      if (!refreshed) return null;
    }

    return getAccessToken();
  }

  /// Vérifier si l'utilisateur est authentifié
  bool isAuthenticated() {
    final token = getAccessToken();
    return token != null && !isAccessTokenExpired();
  }

  /// Décoder le token pour voir ses données
  Map<String, dynamic>? decodeToken() {
    final token = getAccessToken();
    if (token == null) return null;

    try {
      return JwtDecoder.decode(token);
    } catch (e) {
      return null;
    }
  }

  /// Obtenir le temps avant expiration (en secondes)
  int? getTimeUntilExpiration() {
    final expirationMs = _prefs.getInt(_expirationKey);
    if (expirationMs == null) return null;

    final expiration = DateTime.fromMillisecondsSinceEpoch(expirationMs);
    final now = DateTime.now();
    
    return expiration.difference(now).inSeconds;
  }
}
```

---

## 🌐 lib/services/api_client.dart

```dart
import 'package:http/http.dart' as http;
import 'dart:convert';
import 'auth_service.dart';

class ApiClient {
  final AuthService _authService;
  static const String _baseUrl = 'https://ecoles.cloud-cd.com/api';

  ApiClient(this._authService);

  /// Faire une requête GET authentifiée
  Future<http.Response> get(String endpoint) async {
    final token = await _authService.getValidAccessToken();

    if (token == null) {
      throw Exception('Not authenticated - Please login');
    }

    try {
      return await http.get(
        Uri.parse('$_baseUrl$endpoint'),
        headers: {
          'Authorization': 'Bearer $token',
          'Content-Type': 'application/json',
        },
      ).timeout(Duration(seconds: 30));
    } catch (e) {
      throw Exception('API Error: ${e.toString()}');
    }
  }

  /// Faire une requête POST authentifiée
  Future<http.Response> post(
    String endpoint, {
    Map<String, dynamic>? body,
  }) async {
    final token = await _authService.getValidAccessToken();

    if (token == null) {
      throw Exception('Not authenticated - Please login');
    }

    try {
      return await http.post(
        Uri.parse('$_baseUrl$endpoint'),
        headers: {
          'Authorization': 'Bearer $token',
          'Content-Type': 'application/json',
        },
        body: body != null ? jsonEncode(body) : null,
      ).timeout(Duration(seconds: 30));
    } catch (e) {
      throw Exception('API Error: ${e.toString()}');
    }
  }

  /// Faire une requête PATCH authentifiée
  Future<http.Response> patch(
    String endpoint, {
    Map<String, dynamic>? body,
  }) async {
    final token = await _authService.getValidAccessToken();

    if (token == null) {
      throw Exception('Not authenticated - Please login');
    }

    try {
      return await http.patch(
        Uri.parse('$_baseUrl$endpoint'),
        headers: {
          'Authorization': 'Bearer $token',
          'Content-Type': 'application/json',
        },
        body: body != null ? jsonEncode(body) : null,
      ).timeout(Duration(seconds: 30));
    } catch (e) {
      throw Exception('API Error: ${e.toString()}');
    }
  }

  /// Vérifier la connexion et renouveler si nécessaire
  Future<bool> verifyConnection() async {
    try {
      final response = await get('/v1/auth/verify');
      return response.statusCode == 200;
    } catch (e) {
      return false;
    }
  }
}
```

---

## 🎨 lib/screens/login_screen.dart

```dart
import 'package:flutter/material.dart';
import '../services/auth_service.dart';

class LoginScreen extends StatefulWidget {
  final AuthService authService;
  final Function(bool) onLoginSuccess;

  const LoginScreen({
    required this.authService,
    required this.onLoginSuccess,
  });

  @override
  State<LoginScreen> createState() => _LoginScreenState();
}

class _LoginScreenState extends State<LoginScreen> {
  final _usernameController = TextEditingController();
  final _passwordController = TextEditingController();
  bool _isLoading = false;
  String? _errorMessage;

  @override
  void dispose() {
    _usernameController.dispose();
    _passwordController.dispose();
    super.dispose();
  }

  Future<void> _handleLogin() async {
    if (_usernameController.text.isEmpty || _passwordController.text.isEmpty) {
      setState(() {
        _errorMessage = 'Veuillez remplir tous les champs';
      });
      return;
    }

    setState(() {
      _isLoading = true;
      _errorMessage = null;
    });

    final result = await widget.authService.login(
      _usernameController.text,
      _passwordController.text,
    );

    if (result['success']) {
      widget.onLoginSuccess(true);
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text('✓ ${result['message']}')),
        );
      }
    } else {
      setState(() {
        _errorMessage = result['error'];
      });
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text('✗ ${result['error']}')),
        );
      }
    }

    if (mounted) {
      setState(() {
        _isLoading = false;
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: Text('Connexion'),
        centerTitle: true,
      ),
      body: Padding(
        padding: EdgeInsets.all(16),
        child: Column(
          mainAxisAlignment: MainAxisAlignment.center,
          children: [
            TextField(
              controller: _usernameController,
              decoration: InputDecoration(
                labelText: 'Identifiant',
                border: OutlineInputBorder(),
                prefixIcon: Icon(Icons.person),
              ),
              enabled: !_isLoading,
            ),
            SizedBox(height: 16),
            TextField(
              controller: _passwordController,
              obscureText: true,
              decoration: InputDecoration(
                labelText: 'Mot de passe',
                border: OutlineInputBorder(),
                prefixIcon: Icon(Icons.lock),
              ),
              enabled: !_isLoading,
            ),
            if (_errorMessage != null) ...[
              SizedBox(height: 16),
              Text(
                _errorMessage!,
                style: TextStyle(color: Colors.red),
              ),
            ],
            SizedBox(height: 24),
            SizedBox(
              width: double.infinity,
              child: ElevatedButton(
                onPressed: _isLoading ? null : _handleLogin,
                child: _isLoading
                    ? SizedBox(
                        height: 20,
                        width: 20,
                        child: CircularProgressIndicator(),
                      )
                    : Text('Se connecter'),
              ),
            ),
          ],
        ),
      ),
    );
  }
}
```

---

## 🏠 lib/screens/home_screen.dart

```dart
import 'package:flutter/material.dart';
import '../services/auth_service.dart';
import '../services/api_client.dart';

class HomeScreen extends StatefulWidget {
  final AuthService authService;
  final Function() onLogout;

  const HomeScreen({
    required this.authService,
    required this.onLogout,
  });

  @override
  State<HomeScreen> createState() => _HomeScreenState();
}

class _HomeScreenState extends State<HomeScreen> {
  late ApiClient _apiClient;
  Map<String, dynamic>? _userProfile;
  bool _isLoading = true;

  @override
  void initState() {
    super.initState();
    _apiClient = ApiClient(widget.authService);
    _loadUserProfile();
  }

  Future<void> _loadUserProfile() async {
    try {
      final response = await _apiClient.get('/v1/mobile/user/profile');

      if (response.statusCode == 200) {
        final data = jsonDecode(response.body);
        setState(() {
          _userProfile = data['data'];
          _isLoading = false;
        });
      } else {
        throw Exception('Failed to load profile');
      }
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text('Erreur: $e')),
        );
      }
      setState(() {
        _isLoading = false;
      });
    }
  }

  Future<void> _handleLogout() async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text('Déconnexion'),
        content: Text('Êtes-vous sûr de vouloir vous déconnecter?'),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: Text('Non')),
          TextButton(onPressed: () => Navigator.pop(ctx, true), child: Text('Oui')),
        ],
      ),
    );

    if (confirmed == true) {
      await widget.authService.logout();
      widget.onLogout();
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: Text('Accueil'),
        actions: [
          IconButton(
            icon: Icon(Icons.logout),
            onPressed: _handleLogout,
            tooltip: 'Déconnexion',
          ),
        ],
      ),
      body: _isLoading
          ? Center(child: CircularProgressIndicator())
          : _userProfile == null
              ? Center(child: Text('Erreur lors du chargement'))
              : Padding(
                  padding: EdgeInsets.all(16),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        'Bienvenue ${_userProfile!['firstname']}!',
                        style: Theme.of(context).textTheme.headlineSmall,
                      ),
                      SizedBox(height: 24),
                      Card(
                        child: Padding(
                          padding: EdgeInsets.all(16),
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text('Profil', style: Theme.of(context).textTheme.titleMedium),
                              SizedBox(height: 12),
                              Text('Username: ${_userProfile!['username']}'),
                              Text('Email: ${_userProfile!['email']}'),
                              Text('Rôles: ${(_userProfile!['roles'] as List).join(", ")}'),
                            ],
                          ),
                        ),
                      ),
                    ],
                  ),
                ),
    );
  }
}
```

---

## 🚀 lib/main.dart

```dart
import 'package:flutter/material.dart';
import 'services/auth_service.dart';
import 'screens/login_screen.dart';
import 'screens/home_screen.dart';

void main() {
  runApp(const MyApp());
}

class MyApp extends StatefulWidget {
  const MyApp();

  @override
  State<MyApp> createState() => _MyAppState();
}

class _MyAppState extends State<MyApp> {
  late AuthService _authService;
  bool _isAuthenticated = false;
  bool _isInitializing = true;

  @override
  void initState() {
    super.initState();
    _initializeAuth();
  }

  Future<void> _initializeAuth() async {
    _authService = AuthService();
    
    // Attendre l'initialisation
    await Future.delayed(Duration(milliseconds: 100));
    
    setState(() {
      _isAuthenticated = _authService.isAuthenticated();
      _isInitializing = false;
    });
  }

  void _handleLoginSuccess(bool success) {
    setState(() {
      _isAuthenticated = success;
    });
  }

  void _handleLogout() {
    setState(() {
      _isAuthenticated = false;
    });
  }

  @override
  Widget build(BuildContext context) {
    return MaterialApp(
      title: 'Gestionécole',
      theme: ThemeData(
        primarySwatch: Colors.blue,
        useMaterial3: true,
      ),
      home: _isInitializing
          ? Scaffold(
              body: Center(child: CircularProgressIndicator()),
            )
          : _isAuthenticated
              ? HomeScreen(
                  authService: _authService,
                  onLogout: _handleLogout,
                )
              : LoginScreen(
                  authService: _authService,
                  onLoginSuccess: _handleLoginSuccess,
                ),
    );
  }
}
```

---

## 📌 Notes importantes

1. **HTTPS obligatoire en production**
   - Remplacer `https://ecoles.cloud-cd.com/api` par votre URL

2. **Stockage sécurisé**
   - Utiliser `flutter_secure_storage` pour production:
   ```yaml
   flutter_secure_storage: ^8.0.0
   ```

3. **Gestion des erreurs**
   - Le code gère les erreurs réseau et les tokens expirés

4. **Auto-refresh**
   - Les tokens sont automatiquement rafraîchis avant expiration

5. **Logout sécurisé**
   - Révoque tous les tokens côté serveur + suppression locale

---

*Code Flutter complet prêt à intégrer - 2026-11-27*
