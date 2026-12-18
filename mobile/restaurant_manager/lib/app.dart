import 'package:flutter/material.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:lucide_icons/lucide_icons.dart';
import 'core/config/app_flavors.dart';
import 'core/l10n/manager_l10n.dart';
import 'core/network/api_client.dart';
import 'core/storage/secure_token_storage.dart';
import 'core/theme/ros_colors.dart';

class RestoFlowManagerApp extends StatefulWidget {
  final FlavorConfig config;

  const RestoFlowManagerApp({super.key, required this.config});

  @override
  State<RestoFlowManagerApp> createState() => _RestoFlowManagerAppState();
}

class _RestoFlowManagerAppState extends State<RestoFlowManagerApp> {
  final _storage = const SecureTokenStorage();
  late final ManagerApiClient _api = ManagerApiClient(config: widget.config, storage: _storage);
  String _locale = 'en';
  bool _authenticated = false;
  int _tabIndex = 0;

  @override
  void initState() {
    super.initState();
    _bootstrap();
  }

  Future<void> _bootstrap() async {
    final token = await _storage.readToken();
    final savedLocale = await _storage.readLocale();
    if (!mounted) return;
    setState(() {
      _authenticated = token != null && token.isNotEmpty;
      if (savedLocale != null && ['ar', 'fr', 'en'].contains(savedLocale)) {
        _locale = savedLocale;
      }
    });
  }

  Future<void> _switchLocale(String next) async {
    await _storage.saveLocale(next);
    if (mounted) setState(() => _locale = next);
  }

  @override
  Widget build(BuildContext context) {
    return MaterialApp(
      debugShowCheckedModeBanner: false,
      title: ManagerL10n.t(_locale, 'app_title'),
      locale: Locale(_locale),
      supportedLocales: const [Locale('en'), Locale('fr'), Locale('ar')],
      localizationsDelegates: const [
        GlobalMaterialLocalizations.delegate,
        GlobalWidgetsLocalizations.delegate,
        GlobalCupertinoLocalizations.delegate,
      ],
      theme: ThemeData(
        useMaterial3: true,
        colorScheme: ColorScheme.fromSeed(seedColor: RosColors.primary, brightness: Brightness.light),
        scaffoldBackgroundColor: RosColors.bgLight,
      ),
      home: Directionality(
        textDirection: ManagerL10n.isRtl(_locale) ? TextDirection.rtl : TextDirection.ltr,
        child: _authenticated
            ? _ManagerHomeShell(
                api: _api,
                locale: _locale,
                tabIndex: _tabIndex,
                onSelectTab: (idx) => setState(() => _tabIndex = idx),
                onChangeLocale: _switchLocale,
                onLogout: () async {
                  await _storage.clear();
                  if (mounted) setState(() => _authenticated = false);
                },
              )
            : _ManagerLoginScreen(
                api: _api,
                locale: _locale,
                onChangeLocale: _switchLocale,
                onSuccess: () => setState(() => _authenticated = true),
              ),
      ),
    );
  }
}

class _ManagerLoginScreen extends StatefulWidget {
  final ManagerApiClient api;
  final String locale;
  final ValueChanged<String> onChangeLocale;
  final VoidCallback onSuccess;

  const _ManagerLoginScreen({
    required this.api,
    required this.locale,
    required this.onChangeLocale,
    required this.onSuccess,
  });

  @override
  State<_ManagerLoginScreen> createState() => _ManagerLoginScreenState();
}

class _ManagerLoginScreenState extends State<_ManagerLoginScreen> {
  final _emailCtrl = TextEditingController();
  final _passCtrl = TextEditingController();
  bool _loading = false;
  String? _error;

  Future<void> _submit() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      await widget.api.login(_emailCtrl.text.trim(), _passCtrl.text);
      widget.onSuccess();
    } catch (e) {
      setState(() => _error = e.toString());
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: Text(ManagerL10n.t(widget.locale, 'app_title')),
        actions: [
          PopupMenuButton<String>(
            icon: const Icon(LucideIcons.globe),
            onSelected: widget.onChangeLocale,
            itemBuilder: (_) => const [
              PopupMenuItem(value: 'en', child: Text('English')),
              PopupMenuItem(value: 'fr', child: Text('Francais')),
              PopupMenuItem(value: 'ar', child: Text('العربية RTL')),
            ],
          ),
        ],
      ),
      body: Center(
        child: ConstrainedBox(
          constraints: const BoxConstraints(maxWidth: 420),
          child: Card(
            margin: const EdgeInsets.all(20),
            child: Padding(
              padding: const EdgeInsets.all(24),
              child: Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  const Icon(LucideIcons.store, size: 40, color: RosColors.primary),
                  const SizedBox(height: 12),
                  Text(ManagerL10n.t(widget.locale, 'login_title'), style: Theme.of(context).textTheme.titleLarge),
                  const SizedBox(height: 16),
                  if (_error != null)
                    Padding(
                      padding: const EdgeInsets.only(bottom: 12),
                      child: Text(_error!, style: const TextStyle(color: RosColors.danger, fontSize: 12)),
                    ),
                  TextField(
                    controller: _emailCtrl,
                    decoration: InputDecoration(labelText: ManagerL10n.t(widget.locale, 'email')),
                  ),
                  const SizedBox(height: 12),
                  TextField(
                    controller: _passCtrl,
                    obscureText: true,
                    decoration: InputDecoration(labelText: ManagerL10n.t(widget.locale, 'password')),
                  ),
                  const SizedBox(height: 20),
                  FilledButton.icon(
                    onPressed: _loading ? null : _submit,
                    icon: const Icon(LucideIcons.logIn),
                    label: Text(ManagerL10n.t(widget.locale, 'sign_in')),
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

class _ManagerHomeShell extends StatefulWidget {
  final ManagerApiClient api;
  final String locale;
  final int tabIndex;
  final ValueChanged<int> onSelectTab;
  final ValueChanged<String> onChangeLocale;
  final Future<void> Function() onLogout;

  const _ManagerHomeShell({
    required this.api,
    required this.locale,
    required this.tabIndex,
    required this.onSelectTab,
    required this.onChangeLocale,
    required this.onLogout,
  });

  @override
  State<_ManagerHomeShell> createState() => _ManagerHomeShellState();
}

class _ManagerHomeShellState extends State<_ManagerHomeShell> {
  Map<String, dynamic>? _payload;
  String? _error;
  bool _loading = true;

  @override
  void initState() {
    super.initState();
    _loadCurrentTab();
  }

  @override
  void didUpdateWidget(covariant _ManagerHomeShell oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.tabIndex != widget.tabIndex) _loadCurrentTab();
  }

  Future<void> _loadCurrentTab() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final res = switch (widget.tabIndex) {
        0 => await widget.api.getDashboard(),
        1 => await widget.api.getOrders(),
        2 => await widget.api.getProducts(),
        3 => await widget.api.getTables(),
        4 => await widget.api.getInvoices(),
        _ => await widget.api.getAnalytics('30d'),
      };
      if (mounted) setState(() => _payload = res);
    } catch (e) {
      if (mounted) setState(() => _error = e.toString());
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: Text(ManagerL10n.t(widget.locale, 'app_title')),
        actions: [
          IconButton(icon: const Icon(LucideIcons.refreshCw), onPressed: _loadCurrentTab),
          PopupMenuButton<String>(
            icon: const Icon(LucideIcons.globe),
            onSelected: widget.onChangeLocale,
            itemBuilder: (_) => const [
              PopupMenuItem(value: 'en', child: Text('EN')),
              PopupMenuItem(value: 'fr', child: Text('FR')),
              PopupMenuItem(value: 'ar', child: Text('AR RTL')),
            ],
          ),
          IconButton(icon: const Icon(LucideIcons.logOut), onPressed: widget.onLogout),
        ],
      ),
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : _error != null
              ? Center(child: Text(_error!, style: const TextStyle(color: RosColors.danger)))
              : RefreshIndicator(
                  onRefresh: _loadCurrentTab,
                  child: ListView(
                    padding: const EdgeInsets.all(16),
                    children: [
                      Card(
                        child: Padding(
                          padding: const EdgeInsets.all(16),
                          child: Text(
                            _payload.toString(),
                            style: const TextStyle(fontFamily: 'monospace', fontSize: 12),
                          ),
                        ),
                      ),
                    ],
                  ),
                ),
      bottomNavigationBar: NavigationBar(
        selectedIndex: widget.tabIndex,
        onDestinationSelected: widget.onSelectTab,
        destinations: [
          NavigationDestination(icon: const Icon(LucideIcons.layoutDashboard), label: ManagerL10n.t(widget.locale, 'dashboard')),
          NavigationDestination(icon: const Icon(LucideIcons.clipboardList), label: ManagerL10n.t(widget.locale, 'orders')),
          NavigationDestination(icon: const Icon(LucideIcons.utensils), label: ManagerL10n.t(widget.locale, 'catalog')),
          NavigationDestination(icon: const Icon(LucideIcons.qrCode), label: ManagerL10n.t(widget.locale, 'tables')),
          NavigationDestination(icon: const Icon(LucideIcons.fileText), label: ManagerL10n.t(widget.locale, 'invoices')),
          NavigationDestination(icon: const Icon(LucideIcons.barChart3), label: ManagerL10n.t(widget.locale, 'analytics')),
        ],
      ),
    );
  }
}
