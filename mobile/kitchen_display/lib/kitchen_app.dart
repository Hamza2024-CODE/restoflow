import 'dart:async';
import 'dart:convert';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:http/http.dart' as http;
import 'package:lucide_icons/lucide_icons.dart';

class KitchenFlavorConfig {
  final String apiBaseUrl;
  const KitchenFlavorConfig({required this.apiBaseUrl});

  factory KitchenFlavorConfig.fromEnvironment() {
    return const KitchenFlavorConfig(
      apiBaseUrl: String.fromEnvironment('API_BASE_URL', defaultValue: 'http://10.0.2.2:8000/api/v1'),
    );
  }
}

class KitchenBoardClient {
  final KitchenFlavorConfig config;
  final FlutterSecureStorage _storage = const FlutterSecureStorage();
  final http.Client _http;

  KitchenBoardClient({required this.config, http.Client? client}) : _http = client ?? http.Client();

  Future<Map<String, String>> _headers() async {
    final token = await _storage.read(key: 'ros_kds_token');
    final restId = await _storage.read(key: 'ros_kds_rest_id');
    return {
      'Accept': 'application/json',
      'Content-Type': 'application/json',
      if (token != null) 'Authorization': 'Bearer $token',
      if (restId != null) 'X-Restaurant-Id': restId,
    };
  }

  Future<void> login(String email, String password) async {
    final res = await _http.post(
      Uri.parse('${config.apiBaseUrl}/auth/login'),
      headers: const {'Accept': 'application/json', 'Content-Type': 'application/json'},
      body: jsonEncode({'email': email, 'password': password, 'client_app': 'android_kitchen'}),
    );
    final body = jsonDecode(res.body) as Map<String, dynamic>;
    if (res.statusCode >= 400) {
      throw Exception(body['message'] ?? 'Login failed');
    }
    await _storage.write(key: 'ros_kds_token', value: body['token'] as String);
    await _storage.write(key: 'ros_kds_rest_id', value: (body['restaurant']['id']).toString());
  }

  Future<Map<String, dynamic>> fetchBoard({int? stationId}) async {
    final query = stationId != null ? '?station_id=$stationId' : '';
    final res = await _http.get(
      Uri.parse('${config.apiBaseUrl}/restaurant/kitchen/board$query'),
      headers: await _headers(),
    );
    if (res.statusCode >= 400) throw Exception('Board sync error ${res.statusCode}');
    return jsonDecode(res.body) as Map<String, dynamic>;
  }

  Future<void> advanceOrder(String uuid, String action) async {
    final res = await _http.post(
      Uri.parse('${config.apiBaseUrl}/restaurant/kitchen/orders/$uuid/$action'),
      headers: await _headers(),
    );
    if (res.statusCode >= 400) throw Exception('Transition rejected (${res.statusCode})');
  }
}

class RestoFlowKitchenApp extends StatefulWidget {
  final KitchenFlavorConfig config;
  const RestoFlowKitchenApp({super.key, required this.config});

  @override
  State<RestoFlowKitchenApp> createState() => _RestoFlowKitchenAppState();
}

class _RestoFlowKitchenAppState extends State<RestoFlowKitchenApp> {
  late final KitchenBoardClient _client = KitchenBoardClient(config: widget.config);
  final _storage = const FlutterSecureStorage();
  String _locale = 'en';
  bool _authenticated = false;
  bool _soundEnabled = false;
  bool _fullscreen = false;
  bool _offline = false;
  Map<String, dynamic>? _board;
  Timer? _poller;
  int _lastSeenNewCount = 0;

  @override
  void initState() {
    super.initState();
    _initSession();
  }

  @override
  void dispose() {
    _poller?.cancel();
    super.dispose();
  }

  Future<void> _initSession() async {
    final token = await _storage.read(key: 'ros_kds_token');
    if (mounted) {
      setState(() => _authenticated = token != null && token.isNotEmpty);
    }
    if (token != null && token.isNotEmpty) {
      _startPolling();
    }
  }

  void _startPolling() {
    _poller?.cancel();
    _syncBoard();
    _poller = Timer.periodic(const Duration(seconds: 5), (_) => _syncBoard());
  }

  Future<void> _syncBoard() async {
    try {
      final data = await _client.fetchBoard();
      final cols = data['columns'] as Map<String, dynamic>? ?? {};
      final newCount = (cols['new'] as List?)?.length ?? 0;
      if (_soundEnabled && newCount > _lastSeenNewCount) {
        SystemSound.play(SystemSoundType.alert);
      }
      _lastSeenNewCount = newCount;
      if (mounted) {
        setState(() {
          _board = data;
          _offline = false;
        });
      }
    } catch (_) {
      if (mounted) setState(() => _offline = true);
    }
  }

  void _toggleFullscreen() {
    setState(() => _fullscreen = !_fullscreen);
    SystemChrome.setEnabledSystemUIMode(
      _fullscreen ? SystemUiMode.immersiveSticky : SystemUiMode.edgeToEdge,
    );
  }

  @override
  Widget build(BuildContext context) {
    final isRtl = _locale == 'ar';
    return MaterialApp(
      debugShowCheckedModeBanner: false,
      title: 'RestoFlow Kitchen',
      locale: Locale(_locale),
      supportedLocales: const [Locale('en'), Locale('fr'), Locale('ar')],
      localizationsDelegates: const [
        GlobalMaterialLocalizations.delegate,
        GlobalWidgetsLocalizations.delegate,
        GlobalCupertinoLocalizations.delegate,
      ],
      theme: ThemeData.dark(useMaterial3: true).copyWith(
        scaffoldBackgroundColor: const Color(0xFF0F172A),
      ),
      home: Directionality(
        textDirection: isRtl ? TextDirection.rtl : TextDirection.ltr,
        child: _authenticated
            ? Scaffold(
                appBar: AppBar(
                  backgroundColor: const Color(0xFF1E293B),
                  title: const Row(
                    children: [
                      Icon(LucideIcons.chefHat, color: Color(0xFF10B981)),
                      SizedBox(width: 10),
                      Text('RestoFlow Kitchen'),
                    ],
                  ),
                  actions: [
                    if (_offline)
                      const Padding(
                        padding: EdgeInsets.symmetric(horizontal: 8),
                        child: Chip(
                          avatar: Icon(LucideIcons.wifiOff, size: 16, color: Color(0xFFEF4444)),
                          label: Text('Reconnecting'),
                        ),
                      ),
                    IconButton(
                      icon: Icon(_soundEnabled ? LucideIcons.volume2 : LucideIcons.volumeX),
                      onPressed: () => setState(() => _soundEnabled = !_soundEnabled),
                    ),
                    IconButton(
                      icon: Icon(_fullscreen ? LucideIcons.minimize2 : LucideIcons.maximize2),
                      onPressed: _toggleFullscreen,
                    ),
                    PopupMenuButton<String>(
                      icon: const Icon(LucideIcons.globe),
                      onSelected: (loc) => setState(() => _locale = loc),
                      itemBuilder: (_) => const [
                        PopupMenuItem(value: 'en', child: Text('EN')),
                        PopupMenuItem(value: 'fr', child: Text('FR')),
                        PopupMenuItem(value: 'ar', child: Text('AR RTL')),
                      ],
                    ),
                  ],
                ),
                body: _board == null
                    ? const Center(child: CircularProgressIndicator())
                    : Padding(
                        padding: const EdgeInsets.all(12),
                        child: GridView.count(
                          crossAxisCount: MediaQuery.of(context).size.width > 900 ? 4 : 1,
                          crossAxisSpacing: 12,
                          mainAxisSpacing: 12,
                          children: ['new', 'confirmed', 'preparing', 'ready'].map((col) {
                            final items = (_board!['columns']?[col] as List?) ?? const [];
                            return Container(
                              decoration: BoxDecoration(
                                color: const Color(0xFF1E293B),
                                borderRadius: BorderRadius.circular(14),
                                border: Border.all(color: const Color(0xFF334155)),
                              ),
                              padding: const EdgeInsets.all(12),
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  Text('${col.toUpperCase()} (${items.length})',
                                      style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 16)),
                                  const Divider(color: Color(0xFF334155)),
                                  Expanded(
                                    child: ListView.builder(
                                      itemCount: items.length,
                                      itemBuilder: (_, idx) {
                                        final o = items[idx] as Map<String, dynamic>;
                                        return Card(
                                          color: const Color(0xFF0F172A),
                                          child: ListTile(
                                            title: Text('#${o['order_number'] ?? ''}'),
                                            subtitle: Text('${o['order_type'] ?? ''} · ${o['priority'] ?? 'normal'}'),
                                            trailing: col != 'ready'
                                                ? IconButton(
                                                    icon: const Icon(LucideIcons.arrowRightCircle, color: Color(0xFF10B981)),
                                                    onPressed: () async {
                                                      final next = switch (col) {
                                                        'new' => 'confirm',
                                                        'confirmed' => 'start',
                                                        _ => 'ready',
                                                      };
                                                      await _client.advanceOrder(o['uuid'] as String, next);
                                                      await _syncBoard();
                                                    },
                                                  )
                                                : const Icon(LucideIcons.checkCircle2, color: Color(0xFF10B981)),
                                          ),
                                        );
                                      },
                                    ),
                                  ),
                                ],
                              ),
                            );
                          }).toList(),
                        ),
                      ),
              )
            : _KitchenLoginView(
                client: _client,
                onSuccess: () {
                  setState(() => _authenticated = true);
                  _startPolling();
                },
              ),
      ),
    );
  }
}

class _KitchenLoginView extends StatefulWidget {
  final KitchenBoardClient client;
  final VoidCallback onSuccess;
  const _KitchenLoginView({required this.client, required this.onSuccess});

  @override
  State<_KitchenLoginView> createState() => _KitchenLoginViewState();
}

class _KitchenLoginViewState extends State<_KitchenLoginView> {
  final _email = TextEditingController();
  final _pass = TextEditingController();
  String? _err;

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      body: Center(
        child: ConstrainedBox(
          constraints: const BoxConstraints(maxWidth: 400),
          child: Card(
            color: const Color(0xFF1E293B),
            child: Padding(
              padding: const EdgeInsets.all(24),
              child: Column(
                mainAxisSize: MainAxisSize.min,
                children: [
                  const Icon(LucideIcons.chefHat, size: 42, color: Color(0xFF10B981)),
                  const SizedBox(height: 12),
                  const Text('RestoFlow Kitchen Display', style: TextStyle(fontSize: 20, fontWeight: FontWeight.bold)),
                  if (_err != null) Text(_err!, style: const TextStyle(color: Color(0xFFEF4444))),
                  TextField(controller: _email, decoration: const InputDecoration(labelText: 'Email')),
                  TextField(controller: _pass, obscureText: true, decoration: const InputDecoration(labelText: 'Password')),
                  const SizedBox(height: 16),
                  FilledButton(
                    onPressed: () async {
                      try {
                        await widget.client.login(_email.text.trim(), _pass.text);
                        widget.onSuccess();
                      } catch (e) {
                        setState(() => _err = e.toString());
                      }
                    },
                    child: const Text('Connect Kitchen Screen'),
                  ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}
