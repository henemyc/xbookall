import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';
import 'package:gymxbook/core/widgets/ui.dart';
import 'package:gymxbook/features/subscription/screens/subscription_screen.dart';

/// Bottom sheet shown when the server refuses a write with HTTP 423
/// (plan / trial ended → view-only). Replaces the long toast, which Android
/// truncates. One sheet at a time; the caller debounces.
///
/// [payload] = {phase, kind, message, ledger} from ApiClient.planPaused.
Future<void> showPlanPausedSheet(BuildContext context, Map<String, dynamic> payload) {
  return showModalBottomSheet<void>(
    context: context,
    isScrollControlled: true,
    backgroundColor: Colors.transparent,
    builder: (_) => _PlanPausedSheet(payload: payload),
  );
}

class _PlanPausedSheet extends StatelessWidget {
  final Map<String, dynamic> payload;
  const _PlanPausedSheet({required this.payload});

  @override
  Widget build(BuildContext context) {
    final tk = context.tokens;
    final phase = (payload['phase'] ?? 'readonly').toString();
    final paid = (payload['kind'] ?? 'trial').toString() == 'paid';
    final locked = phase == 'locked';
    final ledger = payload['ledger'] is Map ? Map<String, dynamic>.from(payload['ledger']) : const <String, dynamic>{};
    final dues = num.tryParse((ledger['dues_pending'] ?? 0).toString()) ?? 0;
    final expiring = int.tryParse((ledger['expiring_7d'] ?? 0).toString()) ?? 0;
    final members = int.tryParse((ledger['members'] ?? 0).toString()) ?? 0;

    final accent = locked ? AppTheme.danger : AppTheme.brandAmber;
    final title = locked
        ? 'Your gym is paused'
        : paid
            ? 'Subscription expired'
            : 'Free trial ended';
    final sub = locked
        ? 'Adding members, renewals and reminders are locked. Everything you built is safe — ${paid ? 'renew' : 'pick a plan'} and it all resumes instantly.'
        : 'You can still view everything, but adding members, renewals and reminders are paused until you ${paid ? 'renew' : 'choose a plan'}.';

    final facts = <(IconData, String, Color)>[
      if (dues > 0) (Icons.currency_rupee_rounded, '₹${_money(dues)} in member dues is waiting to be collected', AppTheme.warning),
      if (expiring > 0) (Icons.event_busy_rounded, '$expiring membership${expiring == 1 ? '' : 's'} expire this week — reminders are paused', AppTheme.danger),
      if (members > 0) (Icons.shield_rounded, '$members members and all records are kept safe', AppTheme.success),
    ];

    return SafeArea(
      top: false,
      child: Container(
        margin: const EdgeInsets.fromLTRB(10, 0, 10, 10),
        padding: const EdgeInsets.fromLTRB(20, 10, 20, 18),
        decoration: BoxDecoration(
          color: tk.surface,
          borderRadius: BorderRadius.circular(28),
          boxShadow: [BoxShadow(color: Colors.black.withOpacity(.25), blurRadius: 30, offset: const Offset(0, 12))],
        ),
        child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.start, children: [
          const Center(child: SheetHandle()),
          const SizedBox(height: 16),
          Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Container(
              width: 52, height: 52,
              decoration: BoxDecoration(color: accent.withOpacity(.12), borderRadius: BorderRadius.circular(16)),
              child: Icon(locked ? Icons.lock_rounded : Icons.pause_circle_filled_rounded, color: accent, size: 28),
            ),
            const SizedBox(width: 14),
            Expanded(
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Text(title, style: GoogleFonts.spaceGrotesk(fontSize: 21, fontWeight: FontWeight.w800, color: tk.text, height: 1.1)),
                const SizedBox(height: 6),
                Text(sub, style: GoogleFonts.poppins(fontSize: 13, color: tk.textSecondary, height: 1.4)),
              ]),
            ),
          ]),
          if (facts.isNotEmpty) ...[
            const SizedBox(height: 16),
            Container(
              padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 6),
              decoration: BoxDecoration(color: tk.surfaceAlt, borderRadius: BorderRadius.circular(16)),
              child: Column(children: [
                for (var i = 0; i < facts.length; i++) ...[
                  if (i > 0) Divider(height: 1, color: tk.border),
                  Padding(
                    padding: const EdgeInsets.symmetric(vertical: 10),
                    child: Row(children: [
                      Icon(facts[i].$1, size: 18, color: facts[i].$3),
                      const SizedBox(width: 10),
                      Expanded(child: Text(facts[i].$2, style: GoogleFonts.poppins(fontSize: 12.5, fontWeight: FontWeight.w600, color: tk.text, height: 1.3))),
                    ]),
                  ),
                ],
              ]),
            ),
          ],
          const SizedBox(height: 18),
          SizedBox(
            width: double.infinity,
            child: FireButton(
              label: paid ? 'Renew now' : 'Choose a plan',
              icon: Icons.workspace_premium_rounded,
              onPressed: () {
                Navigator.pop(context);
                Navigator.push(context, MaterialPageRoute(builder: (_) => const SubscriptionScreen()));
              },
            ),
          ),
          const SizedBox(height: 6),
          Center(
            child: TextButton(
              onPressed: () => Navigator.pop(context),
              child: Text('Keep viewing', style: GoogleFonts.poppins(fontSize: 13, color: tk.textTertiary, fontWeight: FontWeight.w600)),
            ),
          ),
        ]),
      ),
    );
  }

  static String _money(num n) {
    final s = n.round().toString();
    if (s.length <= 3) return s;
    final last3 = s.substring(s.length - 3);
    var rest = s.substring(0, s.length - 3);
    final parts = <String>[];
    while (rest.length > 2) {
      parts.insert(0, rest.substring(rest.length - 2));
      rest = rest.substring(0, rest.length - 2);
    }
    if (rest.isNotEmpty) parts.insert(0, rest);
    return '${parts.join(',')},$last3';
  }
}
