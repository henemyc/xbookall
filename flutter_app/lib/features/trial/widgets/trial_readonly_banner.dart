import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:google_fonts/google_fonts.dart';
import 'package:gymxbook/core/widgets/ui.dart';
import 'package:gymxbook/features/trial/trial_provider.dart';
import 'package:gymxbook/features/subscription/screens/subscription_screen.dart';

/// Shown when the trial has ended (read-only week) or the gym is locked.
/// Honest, specific, and points at the real cost of not acting:
/// pending dues + paused reminders. Never blocks reading data.
class TrialReadOnlyBanner extends ConsumerWidget {
  final EdgeInsetsGeometry margin;
  const TrialReadOnlyBanner({super.key, this.margin = const EdgeInsets.fromLTRB(16, 0, 16, 14)});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final t = ref.watch(trialProvider);
    if (!t.loaded || !(t.isPaused || t.isGrace)) return const SizedBox.shrink();

    final locked = t.isLocked;
    final grace = t.isGrace;
    final paid = t.isPaidKind;
    final dues = num.tryParse((t.ledger['dues_pending'] ?? 0).toString()) ?? 0;
    final expiring = int.tryParse((t.ledger['expiring_7d'] ?? 0).toString()) ?? 0;
    final members = int.tryParse((t.ledger['members'] ?? 0).toString()) ?? 0;
    final daysToLock = _daysUntil(t.readonlyEndsAt);
    final daysOfGrace = _daysUntil(t.graceEndsAt);
    final duesText = '₹${dues % 1 == 0 ? dues.toInt() : dues}';

    final String title;
    if (grace) {
      title = 'Your subscription has expired';
    } else if (locked) {
      title = 'Your gym is paused';
    } else {
      title = paid ? 'Subscription expired — you’re in view-only mode' : 'Trial ended — you’re in view-only mode';
    }

    final lines = <String>[
      if (grace)
        daysOfGrace == null || daysOfGrace <= 0
            ? 'Everything still works today. From tomorrow the app turns view-only until you renew.'
            : 'Everything still works for $daysOfGrace more day${daysOfGrace == 1 ? '' : 's'}, then the app turns view-only until you renew.',
      if (dues > 0) grace ? '$duesText in member dues is pending — keep the reminders going.' : '$duesText in member dues is sitting uncollected.',
      if (!grace && expiring > 0) '$expiring membership${expiring == 1 ? '' : 's'} expire this week — reminders are paused.',
      if (!grace && members > 0 && dues <= 0 && expiring == 0) 'Your $members members and all records are safe — nothing is deleted.',
      if (!grace && !locked && daysToLock != null)
        daysToLock <= 0 ? 'Editing locks tonight.' : 'You can still view everything for $daysToLock more day${daysToLock == 1 ? '' : 's'}.',
      if (locked) paid ? 'All data is kept safe. Renew and everything resumes instantly.' : 'All data is kept safe. Pick a plan and everything resumes instantly.',
    ];

    return Padding(
      padding: margin,
      child: SurfaceCard(
        padding: const EdgeInsets.fromLTRB(16, 14, 16, 14),
        radius: 20,
        gradient: LinearGradient(
          colors: locked
              ? [const Color(0xFF2B2B2B), const Color(0xFF1A1A1A)]
              : grace
                  ? [const Color(0xFF1F2A3A), const Color(0xFF121A26)]
                  : [const Color(0xFF3A1F0F), const Color(0xFF261207)],
          begin: Alignment.topLeft,
          end: Alignment.bottomRight,
        ),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Expanded(
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Text(title, maxLines: 2, overflow: TextOverflow.ellipsis, style: GoogleFonts.poppins(fontSize: 15, fontWeight: FontWeight.w800, color: Colors.white, height: 1.2)),
                const SizedBox(height: 8),
                ...lines.map((l) => Padding(
                      padding: const EdgeInsets.only(bottom: 4),
                      child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
                        Padding(padding: const EdgeInsets.only(top: 6), child: Container(width: 5, height: 5, decoration: const BoxDecoration(color: AppTheme.brandAmber, shape: BoxShape.circle))),
                        const SizedBox(width: 8),
                        Expanded(child: Text(l, maxLines: 2, overflow: TextOverflow.ellipsis, style: GoogleFonts.poppins(fontSize: 12.5, color: Colors.white.withOpacity(.85), height: 1.35))),
                      ]),
                    )),
              ]),
            ),
            const SizedBox(width: 12),
            Container(
              width: 52,
              height: 52,
              decoration: BoxDecoration(
                shape: BoxShape.circle,
                color: (locked ? AppTheme.danger : grace ? AppTheme.info : AppTheme.brandAmber).withOpacity(.16),
                border: Border.all(color: (locked ? AppTheme.danger : grace ? AppTheme.info : AppTheme.brandAmber).withOpacity(.4), width: 1.5),
              ),
              child: Icon(
                locked ? Icons.lock_rounded : grace ? Icons.hourglass_bottom_rounded : Icons.visibility_rounded,
                color: locked ? AppTheme.danger : grace ? AppTheme.info : AppTheme.brandAmber,
                size: 26,
              ),
            ),
          ]),
          const SizedBox(height: 12),
          SizedBox(
            width: double.infinity,
            child: FireButton(
              label: t.offer != null ? 'Choose plan · ${t.offer!['percent']}% off' : paid ? 'Renew now' : 'Choose a plan',
              onPressed: () => Navigator.push(context, MaterialPageRoute(builder: (_) => const SubscriptionScreen())),
            ),
          ),
        ]),
      ),
    );
  }

  static int? _daysUntil(String? ymd) {
    if (ymd == null) return null;
    final d = DateTime.tryParse(ymd);
    if (d == null) return null;
    final now = DateTime.now();
    return DateTime(d.year, d.month, d.day).difference(DateTime(now.year, now.month, now.day)).inDays;
  }
}
