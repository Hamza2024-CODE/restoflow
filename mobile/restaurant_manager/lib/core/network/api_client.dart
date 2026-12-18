import 'dart:convert';
import 'package:http/http.dart' as http;
import '../config/app_flavors.dart';
import '../storage/secure_token_storage.dart';

class ApiException implements Exception {
  final int statusCode;
  final String message;

  const ApiException(this.statusCode, this.message);

  @override
  String toString() => 'ApiException($statusCode): $message';
}

class ManagerApiClient {
  final FlavorConfig config;
  final SecureTokenStorage storage;
  final http.Client _http;

  ManagerApiClient({
    required this.config,
    required this.storage,
    http.Client? httpClient,
  }) : _http = httpClient ?? http.Client();

  Future<Map<String, String>> _headers() async {
    final token = await storage.readToken();
    final restId = await storage.readRestaurantId();
    final locale = await storage.readLocale() ?? 'en';

    return {
      'Accept': 'application/json',
      'Content-Type': 'application/json',
      'X-Locale': locale,
      if (token != null && token.isNotEmpty) 'Authorization': 'Bearer $token',
      if (restId != null) 'X-Restaurant-Id': restId.toString(),
    };
  }

  Future<Map<String, dynamic>> login(String email, String password) async {
    final res = await _http.post(
      Uri.parse('${config.apiBaseUrl}/auth/login'),
      headers: await _headers(),
      body: jsonEncode({
        'email': email,
        'password': password,
        'client_app': 'android_manager',
      }),
    );

    final body = jsonDecode(res.body) as Map<String, dynamic>;
    if (res.statusCode >= 400) {
      throw ApiException(res.statusCode, body['message']?.toString() ?? 'Authentication failed');
    }

    final token = body['token'] as String;
    final restaurantId = (body['restaurant'] as Map<String, dynamic>)['id'] as int;
    await storage.saveSession(token: token, restaurantId: restaurantId);
    return body;
  }

  Future<Map<String, dynamic>> getDashboard() => _get('/restaurant/dashboard');
  Future<Map<String, dynamic>> getOrders() => _get('/restaurant/orders');
  Future<Map<String, dynamic>> getProducts() => _get('/restaurant/products');
  Future<Map<String, dynamic>> getTables() => _get('/restaurant/tables');
  Future<Map<String, dynamic>> getQrCodes() => _get('/restaurant/qr-codes');
  Future<Map<String, dynamic>> getInvoices() => _get('/restaurant/invoices');
  Future<Map<String, dynamic>> getStaff() => _get('/restaurant/staff');
  Future<Map<String, dynamic>> getAnalytics(String range) => _get('/restaurant/analytics/overview?range=$range');

  Future<Map<String, dynamic>> toggleProductAvailability(int id) async {
    final res = await _http.patch(
      Uri.parse('${config.apiBaseUrl}/restaurant/products/$id/availability'),
      headers: await _headers(),
    );
    return _decode(res);
  }

  Future<Map<String, dynamic>> updateOrderStatus(String uuid, String status) async {
    final res = await _http.patch(
      Uri.parse('${config.apiBaseUrl}/restaurant/orders/$uuid/status'),
      headers: await _headers(),
      body: jsonEncode({'status': status}),
    );
    return _decode(res);
  }

  Future<Map<String, dynamic>> _get(String path) async {
    final res = await _http.get(
      Uri.parse('${config.apiBaseUrl}$path'),
      headers: await _headers(),
    );
    return _decode(res);
  }

  Map<String, dynamic> _decode(http.Response res) {
    final body = jsonDecode(res.body) as Map<String, dynamic>;
    if (res.statusCode >= 400) {
      throw ApiException(res.statusCode, body['message']?.toString() ?? 'Request failed');
    }
    return body;
  }
}
