import 'package:flutter/material.dart';
import 'kitchen_app.dart';

void main() {
  runApp(RestoFlowKitchenApp(config: KitchenFlavorConfig.fromEnvironment()));
}
