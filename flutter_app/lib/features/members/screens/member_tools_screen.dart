import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:gymxbook/core/widgets/ui.dart';
import 'package:gymxbook/core/utils/date_formatter.dart';
import 'package:gymxbook/features/auth/providers/auth_provider.dart';
import 'package:gymxbook/features/members/providers/members_provider.dart';

/// Settings → Member Tools.
/// Housekeeping actions that affect many members at once. Kept out of the
/// Members screen on purpose so they are never one accidental tap away.
class MemberToolsScreen extends ConsumerStatefulWidget {
  const MemberToolsScreen({super.key});
  @override
  ConsumerState<MemberToolsScreen> createState() => _MemberToolsScreenState();
}

class _MemberToolsScreenState extends ConsumerState<MemberToolsScreen> {
  static const _leftColor = Color(0xFF6B7280);
  static const _dayOptions = [30, 60, 90, 120];
  static const _reasons = {
    'no_time': 'Stopped coming',
    'relocated': 'Relocated',
    'other_gym': 'Another gym',
    'financial': 'Financial',
    'health': 'Health',
    'other': 'Other',
  };

  int _days = 60;
  String? _reason;
  Map<String, dynamic>? _preview;
  bool _loading = true;
  bool _failed = false;
  bool _submitting = false;

  @override
  void initState() {
    super.initState();
    _loadPreview();
  }

  Future<void> _loadPreview() async {
    setState(() { _loading = true; _failed = false; _preview = null; });
    try {
      final p = await ref.read(apiClientProvider).previewBulkLeave(_days);
      if (!mounted) return;
      setState(() { _preview = p; _loading = false; });
    } catch (_) {
      if (!mounted) return;
      setState(() { _failed = true; _loading = false; });
    }
  }

  int get _count => int.tryParse((_preview?['count'] ?? 0).toString()) ?? 0;
  List get _members => (_preview?['members'] as List? ?? const []);

  Future<void> _submit() async {
    final count = _count;
    final ok = await showDialog<bool>(context: context, builder: (d) => AlertDialog(
      title: const Text('Mark as Left?'),
      content: Text('$count member${count == 1 ? '' : 's'} expired more than $_days days ago will be moved to the Left list. You can Rejoin anyone later with full history.'),
      actions: [
        TextButton(onPressed: () => Navigator.pop(d, false), child: const Text('Cancel')),
        ElevatedButton(onPressed: () => Navigator.pop(d, true), child: const Text('Yes, mark as Left')),
      ],
    ));
    if (ok != true) return;
    setState(() => _submitting = true);
    try {
      final res = await ref.read(apiClientProvider).bulkMarkLeft(_days, reason: _reason);
      if (!mounted) return;
      Toast.success(context, (res['message'] ?? 'Done').toString());
      // Refresh the members list in the background so counts are right when the user goes back.
      ref.read(membersProvider.notifier).load(status: ref.read(membersProvider).statusFilter);
      setState(() => _submitting = false);
      _loadPreview();
    } catch (e) {
      if (!mounted) return;
      setState(() => _submitting = false);
      Toast.error(context, 'Failed: $e');
    }
  }

  @override
  Widget build(BuildContext context) {
    final count = _count;
    return Scaffold(
      appBar: AppBar(title: const Text('Member Tools')),
      body: ListView(
        padding: const EdgeInsets.fromLTRB(20, 12, 20, 32),
        children: [
          const SectionHeader('Bulk Mark as Left'),
          const SizedBox(height: 12),
          SurfaceCard(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Row(children: [
                const IconBadge(Icons.person_remove_alt_1_rounded, color: _leftColor),
                const SizedBox(width: 12),
                Expanded(child: Text(
                  'Move long-expired members to the Left list. They leave all member counts, their phone numbers become reusable and all history is kept. Frozen members are skipped.',
                  style: context.typo.bodySmall?.copyWith(color: context.tokens.textSecondary),
                )),
              ]),
              const SizedBox(height: 18),
              Text('Expired more than', style: context.typo.labelLarge),
              const SizedBox(height: 8),
              Wrap(spacing: 8, runSpacing: 8, children: _dayOptions.map((d) => ChoiceChip(
                label: Text('$d days'),
                selected: _days == d,
                selectedColor: AppTheme.brand.withOpacity(0.15),
                onSelected: (_submitting || _loading) ? null : (_) { setState(() => _days = d); _loadPreview(); },
              )).toList()),
              const SizedBox(height: 16),
              Text('Reason (optional)', style: context.typo.labelLarge),
              const SizedBox(height: 8),
              Wrap(spacing: 8, runSpacing: 8, children: _reasons.entries.map((e) => ChoiceChip(
                label: Text(e.value),
                selected: _reason == e.key,
                onSelected: _submitting ? null : (_) => setState(() => _reason = _reason == e.key ? null : e.key),
              )).toList()),
            ]),
          ),
          const SizedBox(height: 16),
          const SectionHeader('Preview'),
          const SizedBox(height: 12),
          SurfaceCard(
            child: _loading
                ? const Center(child: Padding(padding: EdgeInsets.all(12), child: SizedBox(width: 24, height: 24, child: CircularProgressIndicator(strokeWidth: 2))))
                : _failed
                    ? ErrorRetry(message: 'Could not load preview.', onRetry: _loadPreview)
                    : count == 0
                        ? Row(children: [
                            const Icon(Icons.check_circle_rounded, color: AppTheme.success, size: 20),
                            const SizedBox(width: 10),
                            Expanded(child: Text('No members expired more than $_days days ago. Nothing to clean up.', style: context.typo.bodyMedium)),
                          ])
                        : Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                            Text('$count member${count == 1 ? '' : 's'} will be marked as Left', style: context.typo.titleSmall),
                            const SizedBox(height: 10),
                            ..._members.map((m) => Padding(
                              padding: const EdgeInsets.symmetric(vertical: 5),
                              child: Row(children: [
                                GxAvatar(name: (m['name'] ?? '?').toString(), size: 30),
                                const SizedBox(width: 10),
                                Expanded(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                                  Text((m['name'] ?? '').toString(), style: context.typo.bodyMedium?.copyWith(fontWeight: FontWeight.w600), overflow: TextOverflow.ellipsis),
                                  Text((m['phone_number'] ?? '').toString(), style: context.typo.bodySmall?.copyWith(color: context.tokens.textTertiary)),
                                ])),
                                Text('exp. ${DateFormatter.formatDate((m['expiry_date'] ?? '').toString())}', style: context.typo.bodySmall?.copyWith(color: AppTheme.danger, fontWeight: FontWeight.w600)),
                              ]),
                            )),
                          ]),
          ),
          const SizedBox(height: 22),
          FireButton(
            label: count > 0 ? 'Mark $count as Left' : 'Mark as Left',
            icon: Icons.person_remove_alt_1_rounded,
            loading: _submitting,
            onPressed: (count == 0 || _loading || _submitting) ? null : _submit,
          ),
        ],
      ),
    );
  }
}
