# RestoFlow Android Applications (Flutter + PWA)

This directory contains the two Flutter Android / Tablet / iOS applications sharing the versioned Laravel API (`/api/v1`):

1. **`mobile/restaurant_manager`** (`com.restaurantos.manager`) — Manager portal (Dashboard, Orders, Menu/Catalog, Tables & QR, Invoices, Analytics, EN/FR/AR RTL).
2. **`mobile/kitchen_display`** (`com.restaurantos.kitchen`) — Kitchen Display System (Dark-first KDS board, sound alerts, fullscreen, polling reconnection, AR RTL/FR/EN).

## Environment Verification Status
On this local development machine, `flutter` and `dart` CLI binaries were not installed (`which flutter` -> not found), so **APK / AAB compilation and `flutter test` have not been executed locally**. The web **iOS/Android PWA (`manifest.webmanifest` + `/sw.js`)** and `/downloads` release controller (`GET /api/v1/public/apps`) are live immediately.

## Building Signed Release APK / App Bundle (Where Flutter SDK is Installed)

```bash
cd mobile/restaurant_manager
flutter pub get
flutter test
flutter build apk --release --flavor prod -t lib/main_prod.dart \
  --dart-define=API_BASE_URL=https://your-domain.com/api/v1
flutter build appbundle --release --flavor prod -t lib/main_prod.dart \
  --dart-define=API_BASE_URL=https://your-domain.com/api/v1
```

Repeat in `mobile/kitchen_display`. Once compiled, upload the `.apk` files into `backend/storage/app/public/releases/restaurant-manager.apk` and `kitchen-display.apk` so `GET /api/v1/public/apps/{app}/download` serves them directly from `/downloads`.
