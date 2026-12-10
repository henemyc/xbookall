import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:shared_preferences/shared_preferences.dart';

/// Visual layout of the Reports tab. Chosen from Settings → Appearance.
///
/// - classic : the original long-scroll page (calendar, stat grid, charts, lists)
/// - compact : dense KPI strip + tabbed renewals list (default)
/// - tiles   : 3-column tile grid, each tile opens its member list
/// - focus   : gradient money hero + 14-day renewal timeline
enum ReportStyle {
  classic('classic', 'Classic', Icons.view_agenda_outlined, 'Original full page'),
  compact('compact', 'Compact', Icons.view_list_rounded, 'Dense list, everything on one screen'),
  tiles('tiles', 'Tiles', Icons.grid_view_rounded, 'Big-number tile grid'),
  focus('focus', 'Focus', Icons.timeline_rounded, 'Money hero + renewal timeline');

  const ReportStyle(this.key, this.label, this.icon, this.hint);
  final String key;
  final String label;
  final IconData icon;
  final String hint;

  static ReportStyle fromKey(String? k) => ReportStyle.values.firstWhere((s) => s.key == k, orElse: () => ReportStyle.compact);
}

final reportStyleProvider = StateNotifierProvider<ReportStyleNotifier, ReportStyle>((ref) => ReportStyleNotifier());

class ReportStyleNotifier extends StateNotifier<ReportStyle> {
  ReportStyleNotifier() : super(ReportStyle.compact) {
    _load();
  }

  static const _key = 'report_style';

  Future<void> _load() async {
    try {
      final prefs = await SharedPreferences.getInstance();
      state = ReportStyle.fromKey(prefs.getString(_key));
    } catch (_) {}
  }

  Future<void> set(ReportStyle style) async {
    state = style;
    try {
      final prefs = await SharedPreferences.getInstance();
      await prefs.setString(_key, style.key);
    } catch (_) {}
  }
}
