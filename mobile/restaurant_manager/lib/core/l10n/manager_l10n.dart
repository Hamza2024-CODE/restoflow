class ManagerL10n {
  static const Map<String, Map<String, String>> _strings = {
    'en': {
      'app_title': 'RestoFlow Manager',
      'login_title': 'Manager Sign In',
      'email': 'Email',
      'password': 'Password',
      'sign_in': 'Sign In',
      'dashboard': 'Dashboard',
      'orders': 'Orders',
      'catalog': 'Menu & Products',
      'tables': 'Tables & QR',
      'invoices': 'Invoices',
      'analytics': 'Analytics',
      'staff': 'Staff',
      'settings': 'Settings',
      'offline_notice': 'Network unavailable. Retrying securely...',
      'logout': 'Sign Out',
    },
    'fr': {
      'app_title': 'RestoFlow Manager',
      'login_title': 'Connexion Gerant',
      'email': 'Email',
      'password': 'Mot de passe',
      'sign_in': 'Se connecter',
      'dashboard': 'Tableau de bord',
      'orders': 'Commandes',
      'catalog': 'Menu & Produits',
      'tables': 'Tables & QR',
      'invoices': 'Factures',
      'analytics': 'Analytique',
      'staff': 'Equipe',
      'settings': 'Parametres',
      'offline_notice': 'Reseau indisponible. Nouvelle tentative...',
      'logout': 'Deconnexion',
    },
    'ar': {
      'app_title': 'مدير RestoFlow',
      'login_title': 'تسجيل دخول المدير',
      'email': 'البريد الإلكتروني',
      'password': 'كلمة المرور',
      'sign_in': 'تسجيل الدخول',
      'dashboard': 'لوحة القيادة',
      'orders': 'الطلبات',
      'catalog': 'القائمة والمنتجات',
      'tables': 'الطاولات و QR',
      'invoices': 'الفواتير',
      'analytics': 'التحليلات',
      'staff': 'طاقم العمل',
      'settings': 'الإعدادات',
      'offline_notice': 'الاتصال بالشبكة منقطع. جاري إعادة المحاولة...',
      'logout': 'تسجيل الخروج',
    },
  };

  static String t(String locale, String key) {
    return _strings[locale]?[key] ?? _strings['en']?[key] ?? key;
  }

  static bool isRtl(String locale) => locale == 'ar';
}
