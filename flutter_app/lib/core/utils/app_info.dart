import 'package:package_info_plus/package_info_plus.dart';

/// Runtime app metadata read from the installed build (pubspec `version:`),
/// so the version never has to be hard-coded in Dart again.
///
/// Call [AppInfo.init] once in `main()` before `runApp`.
class AppInfo {
  AppInfo._();

  /// Used only if the platform lookup fails (should not happen on a real device).
  static const String _fallbackVersion = '0.0.0';

  static String _version = _fallbackVersion;
  static String _buildNumber = '';
  static String _packageName = '';
  static String _appName = '';

  /// e.g. "1.2.6"
  static String get version => _version;

  /// e.g. "10"
  static String get buildNumber => _buildNumber;

  /// e.g. "1.2.6+10" (or just "1.2.6" if build number is unknown)
  static String get fullVersion => _buildNumber.isEmpty ? _version : '$_version+$_buildNumber';

  static String get packageName => _packageName;
  static String get appName => _appName;

  static bool _ready = false;
  static bool get isReady => _ready;

  static Future<void> init() async {
    if (_ready) return;
    try {
      final info = await PackageInfo.fromPlatform();
      _version = info.version.isNotEmpty ? info.version : _fallbackVersion;
      _buildNumber = info.buildNumber;
      _packageName = info.packageName;
      _appName = info.appName;
    } catch (_) {
      // keep fallbacks
    }
    _ready = true;
  }
}
