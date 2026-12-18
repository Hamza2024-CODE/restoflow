import 'package:flutter_secure_storage/flutter_secure_storage.dart';

class SecureTokenStorage {
  static const _tokenKey = 'ros_manager_api_token';
  static const _restaurantIdKey = 'ros_manager_restaurant_id';
  static const _localeKey = 'ros_manager_locale';

  final FlutterSecureStorage _storage;

  const SecureTokenStorage({FlutterSecureStorage? storage})
      : _storage = storage ?? const FlutterSecureStorage();

  Future<void> saveSession({required String token, required int restaurantId}) async {
    await _storage.write(key: _tokenKey, value: token);
    await _storage.write(key: _restaurantIdKey, value: restaurantId.toString());
  }

  Future<String?> readToken() => _storage.read(key: _tokenKey);

  Future<int?> readRestaurantId() async {
    final raw = await _storage.read(key: _restaurantIdKey);
    return raw != null ? int.tryParse(raw) : null;
  }

  Future<void> saveLocale(String code) => _storage.write(key: _localeKey, value: code);

  Future<String?> readLocale() => _storage.read(key: _localeKey);

  Future<void> clear() async {
    await _storage.delete(key: _tokenKey);
    await _storage.delete(key: _restaurantIdKey);
  }
}
