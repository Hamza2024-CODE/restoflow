import 'package:flutter_test/flutter_test.dart';
import 'package:restoflow_kitchen/kitchen_app.dart';

void main() {
  test('KitchenFlavorConfig loads API endpoint from environment safely', () {
    final cfg = KitchenFlavorConfig.fromEnvironment();
    expect(cfg.apiBaseUrl.endsWith('/api/v1'), isTrue);
  });
}
