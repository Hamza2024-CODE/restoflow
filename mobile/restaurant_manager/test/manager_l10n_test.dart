import 'package:flutter_test/flutter_test.dart';
import 'package:restoflow_manager/core/l10n/manager_l10n.dart';

void main() {
  test('ManagerL10n resolves AR RTL and EN/FR translations', () {
    expect(ManagerL10n.isRtl('ar'), isTrue);
    expect(ManagerL10n.isRtl('fr'), isFalse);
    expect(ManagerL10n.t('ar', 'dashboard'), 'لوحة القيادة');
    expect(ManagerL10n.t('fr', 'orders'), 'Commandes');
  });
}
