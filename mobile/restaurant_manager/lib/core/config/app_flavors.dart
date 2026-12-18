enum AppFlavor { dev, staging, prod }

class FlavorConfig {
  final AppFlavor flavor;
  final String apiBaseUrl;

  const FlavorConfig({required this.flavor, required this.apiBaseUrl});

  static FlavorConfig fromEnvironment(AppFlavor fallback) {
    const rawUrl = String.fromEnvironment('API_BASE_URL', defaultValue: 'http://10.0.2.2:8000/api/v1');
    return FlavorConfig(flavor: fallback, apiBaseUrl: rawUrl);
  }
}
