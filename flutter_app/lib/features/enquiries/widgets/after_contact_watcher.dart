import 'dart:async';
import 'package:flutter/widgets.dart';
import 'package:url_launcher/url_launcher.dart';

/// Launches an external app (dialer / WhatsApp) and completes when the user
/// comes back to this app, so the caller can immediately ask for the outcome.
///
/// Flow: launch → wait for the app to go to background (paused/hidden) →
/// wait for it to be resumed → complete `true`.
/// Completes `false` if the URL could not be launched. If the app never
/// went to background (e.g. dialer opened as an overlay on some devices)
/// we fall back to a short delay and still return `true` so the prompt
/// appears.
class AfterContactWatcher with WidgetsBindingObserver {
  AfterContactWatcher._();

  static Future<bool> launchAndWaitForResume(String url, {Duration timeout = const Duration(minutes: 30)}) async {
    final watcher = AfterContactWatcher._();
    WidgetsBinding.instance.addObserver(watcher);
    bool launched;
    try {
      launched = await launchUrl(Uri.parse(url), mode: LaunchMode.externalApplication);
    } catch (_) {
      launched = false;
    }
    if (!launched) {
      WidgetsBinding.instance.removeObserver(watcher);
      return false;
    }

    try {
      // Give the OS a moment to actually background us; if it doesn't
      // happen (rare), don't hang — show the prompt anyway.
      final wentBackground = await watcher._paused.future.timeout(const Duration(seconds: 4), onTimeout: () => false);
      if (!wentBackground) {
        await Future.delayed(const Duration(milliseconds: 600));
        return true;
      }
      await watcher._resumed.future.timeout(timeout, onTimeout: () {});
      return true;
    } finally {
      WidgetsBinding.instance.removeObserver(watcher);
    }
  }

  final Completer<bool> _paused = Completer<bool>();
  final Completer<void> _resumed = Completer<void>();

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if ((state == AppLifecycleState.paused || state == AppLifecycleState.inactive) && !_paused.isCompleted) {
      _paused.complete(true);
    }
    if (state == AppLifecycleState.resumed && _paused.isCompleted && !_resumed.isCompleted) {
      _resumed.complete();
    }
  }
}
