import 'package:flutter/material.dart';
import 'app.dart';
import 'core/config/app_flavors.dart';

void main() {
  runApp(RestoFlowManagerApp(config: FlavorConfig.fromEnvironment(AppFlavor.staging)));
}
