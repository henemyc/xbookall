import 'dart:async';

import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';
import 'package:gymxbook/core/widgets/ui.dart';
import '../models/paywall_data.dart';
import 'plan_carousel.dart';
import 'tier_emblem.dart';

/// Single-screen paywall. Pure UI: takes [PaywallData], reports the user's
/// choice through [onPay]. No network, no providers — so it can be rendered
/// in widget tests at 320 px to catch overflow.
///
///   1. Hero (status + loss-framed line + days dial)
///   2. Offer strip
///   3. Period picker + swipe plan carousel
///   4. "Help me choose" WhatsApp card, trust line, remind-later
///   5. Fixed pay bar (Column, not Stack — content can never hide behind it)
class PaywallView extends StatefulWidget {
  final PaywallData data;
  final void Function(PlanTier tier, PlanPrice price) onPay;
  final VoidCallback? onRemindLater;
  final bool showPayBar;

  const PaywallView({super.key, required this.data, required this.onPay, this.onRemindLater, this.showPayBar = true});

  @override
  State<PaywallView> createState() => _PaywallViewState();
}

class _PaywallViewState extends State<PaywallView> {
  PlanTier? tier;
  int months = 12;

  @override
  void initState() {
    super.initState();
    tier = widget.data.defaultTier;
    final ds = widget.data.durations;
    months = ds.contains(widget.data.defaultMonths) ? widget.data.defaultMonths : (ds.isNotEmpty ? ds.last : 12);
  }

  PaywallData get d => widget.data;
  PlanPrice? get price => tier?.priceFor(months);
  Color get color => TierEmblem.colorFor(tier?.code ?? 'bronze');

  PaywallCtl get _ctl => PaywallCtl(
        data: d,
        tier: tier,
        months: months,
        selectTier: (t) => setState(() => tier = t),
        selectMonths: (m) => setState(() => months = m),
      );

  @override
  Widget build(BuildContext context) {
    final body = ListView(
      // Pay bar sits BELOW this list in a Column, so only a small breathing
      // space is needed here — nothing can scroll underneath it.
      padding: EdgeInsets.fromLTRB(16, 12, 16, widget.showPayBar ? 20 : 24 + context.navSpace),
      children: [
        PaywallHero(data: d),
        if (d.offerLive) ...[const SizedBox(height: 10), _OfferStrip(data: d)],
        const SizedBox(height: 20),
        if (d.tiers.isEmpty)
          const EmptyState(icon: Icons.workspace_premium_rounded, title: 'Plans not configured', subtitle: 'Please contact support or ask Super Admin to run System Update.')
        else ...[
          PlanCarousel(c: _ctl),
          const SizedBox(height: 16),
          HelpChooseCard(data: d),
          if (d.supportPhone.isNotEmpty) const SizedBox(height: 16),
          _trustLine(),
          if (widget.onRemindLater != null && d.trialPhase == 'trial') ...[
            const SizedBox(height: 6),
            Center(
              child: TextButton(
                onPressed: widget.onRemindLater,
                child: Text('Not now, remind me before the trial ends',
                    style: context.typo.bodySmall?.copyWith(color: context.tokens.textTertiary, decoration: TextDecoration.underline)),
              ),
            ),
          ],
        ],
      ],
    );

    if (!widget.showPayBar) return body;
    return Column(children: [
      Expanded(child: body),
      _payBar(),
    ]);
  }

  Widget _trustLine() {
    final tk = context.tokens;
    Widget item(IconData ic, String t) => Expanded(
          child: Row(mainAxisAlignment: MainAxisAlignment.center, children: [
            Icon(ic, size: 14, color: AppTheme.brand),
            const SizedBox(width: 4),
            Flexible(child: Text(t, maxLines: 1, overflow: TextOverflow.ellipsis, style: GoogleFonts.poppins(fontSize: 11, fontWeight: FontWeight.w600, color: tk.textSecondary))),
          ]),
        );
    return Column(children: [
      Row(children: [item(Icons.flash_on_rounded, 'Instant activation'), item(Icons.lock_rounded, 'Secure UPI / cards')]),
      const SizedBox(height: 8),
      Text(
        d.liveGyms >= 10 ? '${d.liveGyms} gyms are live on GymXBook · data is never deleted' : 'Cancel-friendly · upgrade anytime · data is never deleted',
        maxLines: 1, overflow: TextOverflow.ellipsis, textAlign: TextAlign.center,
        style: GoogleFonts.poppins(fontSize: 11, color: tk.textTertiary),
      ),
    ]);
  }

  // ── 4. Sticky pay bar ─────────────────────────────────────────────────
  Widget _payBar() {
    final tk = context.tokens;
    final t = tier;
    final p = price;
    final enabled = t != null && p != null && !t.comingSoon;
    final isCurrent = t != null && t.id == d.currentTierId;
    return Container(
      decoration: BoxDecoration(
        color: tk.surface,
        border: Border(top: BorderSide(color: tk.border)),
        boxShadow: [BoxShadow(color: Colors.black.withOpacity(.08), blurRadius: 20, offset: const Offset(0, -6), spreadRadius: -8)],
      ),
      child: SafeArea(
        top: false,
        child: Padding(
          padding: const EdgeInsets.fromLTRB(16, 10, 16, 10),
          child: Row(children: [
            Expanded(
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, mainAxisSize: MainAxisSize.min, children: [
                Text(t == null ? '' : '${t.name} · ${durationLabel(months)}', maxLines: 1, overflow: TextOverflow.ellipsis,
                    style: GoogleFonts.poppins(fontSize: 11, fontWeight: FontWeight.w600, color: tk.textTertiary)),
                FittedBox(
                  fit: BoxFit.scaleDown,
                  alignment: Alignment.centerLeft,
                  child: Text(p == null ? '—' : '₹${money(p.price)}',
                      style: GoogleFonts.spaceGrotesk(fontSize: 22, fontWeight: FontWeight.w900, color: tk.text, height: 1.1)),
                ),
              ]),
            ),
            const SizedBox(width: 12),
            ConstrainedBox(
              constraints: const BoxConstraints(minWidth: 132, maxWidth: 170),
              child: Pressable(
                radius: 16,
                onTap: enabled ? () => widget.onPay(t, p) : () {},
                child: Container(
                  height: 50,
                  alignment: Alignment.center,
                  padding: const EdgeInsets.symmetric(horizontal: 14),
                  decoration: BoxDecoration(
                    gradient: enabled ? LinearGradient(colors: [color, color.withOpacity(.85)]) : null,
                    color: enabled ? null : tk.surfaceAlt,
                    borderRadius: BorderRadius.circular(16),
                    boxShadow: enabled ? [BoxShadow(color: color.withOpacity(.32), blurRadius: 14, offset: const Offset(0, 6))] : null,
                  ),
                  child: Row(mainAxisSize: MainAxisSize.min, children: [
                    Icon(Icons.lock_rounded, size: 15, color: enabled ? Colors.white : tk.textTertiary),
                    const SizedBox(width: 6),
                    Flexible(
                      child: Text(
                        t == null ? 'Select plan' : t.comingSoon ? 'Coming soon' : isCurrent ? 'Renew now' : 'Pay securely',
                        maxLines: 1, overflow: TextOverflow.ellipsis,
                        style: GoogleFonts.poppins(fontSize: 14, fontWeight: FontWeight.w800, color: enabled ? Colors.white : tk.textTertiary),
                      ),
                    ),
                  ]),
                ),
              ),
            ),
          ]),
        ),
      ),
    );
  }
}

// ── 1. Hero ──────────────────────────────────────────────────────────────
/// Status hero — also used standalone on iOS (no purchase path there).
class PaywallHero extends StatelessWidget {
  final PaywallData data;
  const PaywallHero({super.key, required this.data});

  @override
  Widget build(BuildContext context) {
    final d = data;
    final paused = d.isPaused || d.expired;
    final expiringSoon = !d.expired && d.daysLeft != null && d.daysLeft! <= 7;

    final String chip;
    final Color accent;
    if (d.isTrial) {
      chip = d.trialPhase == 'locked' ? 'PAUSED' : d.trialPhase == 'readonly' ? 'VIEW-ONLY' : 'FREE TRIAL';
      accent = d.isPaused ? AppTheme.danger : AppTheme.brandAmber;
    } else {
      chip = d.trialPhase == 'locked' ? 'PAUSED' : d.trialPhase == 'readonly' ? 'VIEW-ONLY' : d.expired ? 'EXPIRED' : expiringSoon ? 'EXPIRING SOON' : 'ACTIVE';
      accent = d.expired ? AppTheme.danger : expiringSoon ? AppTheme.warning : AppTheme.success;
    }

    // ONE loss-framed sentence, picked by impact.
    final expiring = d.ledgerInt('expiring_7d');
    final dues = d.ledgerNum('dues_pending');
    final members = d.ledgerInt('members');
    final String headline;
    final String sub;
    if (d.isTrial) {
      if (expiring > 0) {
        headline = '$expiring membership${expiring == 1 ? '' : 's'} expire this week';
        sub = d.isPaused ? 'Renewal reminders are paused. Pick a plan and they go out today.' : 'Reminders stop when the trial ends. Keep them running.';
      } else if (dues > 0) {
        headline = '₹${money(dues)} in dues is uncollected';
        sub = d.isPaused ? 'Payment reminders are paused. Pick a plan to start collecting.' : 'GymXBook chases this for you — only while your plan is active.';
      } else if (members > 0) {
        headline = '$members members are set up';
        sub = d.isPaused ? 'Everything is saved. Pick a plan and it all switches back on.' : 'Nothing to set up again. Keep them, their plans and their history.';
      } else {
        headline = d.isPaused ? 'Your gym is paused' : 'Run your gym from your phone';
        sub = d.isPaused ? 'Pick a plan and everything switches back on instantly.' : 'Members, dues, reminders and attendance — in one place.';
      }
    } else if (d.expired && (expiring > 0 || dues > 0 || members > 0)) {
      // Expired paid gym: same loss-framing as the trial, "renew" wording.
      if (expiring > 0) {
        headline = '$expiring membership${expiring == 1 ? '' : 's'} expire this week';
        sub = d.isPaused ? 'Renewal reminders are paused. Renew and they go out today.' : 'Reminders stop soon. Renew to keep them running.';
      } else if (dues > 0) {
        headline = '₹${money(dues)} in dues is uncollected';
        sub = d.isPaused ? 'Payment reminders are paused. Renew to start collecting.' : 'GymXBook chases this for you — renew to keep it going.';
      } else {
        headline = '$members members are set up';
        sub = d.isPaused ? 'Everything is saved. Renew and it all switches back on.' : 'Nothing is lost. Renew to keep everything running.';
      }
    } else {
      headline = d.currentPlanName.isEmpty ? 'No active plan' : d.currentPlanName;
      sub = d.expired
          ? 'Renew to switch reminders and member access back on.'
          : d.daysLeft != null
              ? 'Valid for ${d.daysLeft} more day${d.daysLeft == 1 ? '' : 's'}${d.expiryDate != null ? ' · till ${d.expiryDate}' : ''}'
              : 'Manage your plan below.';
    }

    return Container(
      padding: const EdgeInsets.fromLTRB(18, 16, 14, 16),
      decoration: BoxDecoration(
        gradient: const LinearGradient(begin: Alignment.topLeft, end: Alignment.bottomRight, colors: [Color(0xFF0F172A), Color(0xFF1E1B4B)]),
        borderRadius: BorderRadius.circular(24),
        boxShadow: [BoxShadow(color: Colors.black.withOpacity(.2), blurRadius: 22, offset: const Offset(0, 10), spreadRadius: -8)],
      ),
      child: Row(crossAxisAlignment: CrossAxisAlignment.center, children: [
        Expanded(
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, mainAxisSize: MainAxisSize.min, children: [
            Container(
              padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 4),
              decoration: BoxDecoration(color: accent.withOpacity(.18), borderRadius: BorderRadius.circular(999)),
              child: Text(chip, style: GoogleFonts.poppins(fontSize: 9.5, fontWeight: FontWeight.w900, color: accent, letterSpacing: .7)),
            ),
            const SizedBox(height: 10),
            Text(headline, maxLines: 2, overflow: TextOverflow.ellipsis, style: GoogleFonts.spaceGrotesk(fontSize: 19, fontWeight: FontWeight.w900, color: Colors.white, height: 1.15)),
            const SizedBox(height: 5),
            Text(sub, maxLines: 3, overflow: TextOverflow.ellipsis, style: GoogleFonts.poppins(fontSize: 11.5, color: Colors.white70, height: 1.35)),
          ]),
        ),
        const SizedBox(width: 12),
        _Dial(data: d, accent: accent, paused: paused),
      ]),
    );
  }
}

class _Dial extends StatelessWidget {
  final PaywallData data;
  final Color accent;
  final bool paused;
  const _Dial({required this.data, required this.accent, required this.paused});

  @override
  Widget build(BuildContext context) {
    final total = data.isTrial ? 21 : 30;
    final left = (data.daysLeft ?? 0).clamp(0, total);
    return SizedBox(
      width: 76,
      height: 76,
      child: Stack(alignment: Alignment.center, children: [
        SizedBox.expand(
          child: TweenAnimationBuilder<double>(
            tween: Tween(begin: 0, end: paused ? 1 : left / total),
            duration: const Duration(milliseconds: 800),
            curve: Curves.easeOutCubic,
            builder: (_, v, __) => CircularProgressIndicator(
              value: v,
              strokeWidth: 6,
              strokeCap: StrokeCap.round,
              backgroundColor: Colors.white.withOpacity(.10),
              valueColor: AlwaysStoppedAnimation(accent),
            ),
          ),
        ),
        if (paused)
          Icon(data.trialPhase == 'readonly' ? Icons.visibility_rounded : Icons.lock_rounded, color: accent, size: 26)
        else
          Column(mainAxisSize: MainAxisSize.min, children: [
            Text('$left', style: GoogleFonts.spaceGrotesk(fontSize: 22, fontWeight: FontWeight.w900, color: Colors.white, height: 1)),
            Text(left == 1 ? 'day' : 'days', style: GoogleFonts.poppins(fontSize: 9, color: Colors.white60)),
          ]),
      ]),
    );
  }
}

// ── Offer strip ──────────────────────────────────────────────────────────
class _OfferStrip extends StatefulWidget {
  final PaywallData data;
  const _OfferStrip({required this.data});
  @override
  State<_OfferStrip> createState() => _OfferStripState();
}

class _OfferStripState extends State<_OfferStrip> {
  late int _secs = widget.data.offerSeconds;
  Timer? _t;

  @override
  void initState() {
    super.initState();
    _t = Timer.periodic(const Duration(seconds: 1), (_) {
      if (!mounted) return;
      if (_secs <= 0) { _t?.cancel(); return; }
      setState(() => _secs--);
    });
  }

  @override
  void dispose() { _t?.cancel(); super.dispose(); }

  String get _label {
    final d = _secs ~/ 86400, h = (_secs % 86400) ~/ 3600, m = (_secs % 3600) ~/ 60, s = _secs % 60;
    if (d > 0) return '${d}d ${h}h';
    if (h > 0) return '${h}h ${m}m';
    return '${m}m ${s.toString().padLeft(2, '0')}s';
  }

  @override
  Widget build(BuildContext context) {
    if (_secs <= 0) return const SizedBox.shrink();
    final pct = widget.data.offerPercent;
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 9),
      decoration: BoxDecoration(color: const Color(0xFF4338CA).withOpacity(.10), borderRadius: BorderRadius.circular(12), border: Border.all(color: const Color(0xFF4338CA).withOpacity(.25))),
      child: Row(children: [
        const Icon(Icons.local_offer_rounded, color: Color(0xFF4338CA), size: 16),
        const SizedBox(width: 8),
        Expanded(child: Text(pct != null ? '$pct% off your first year — trial offer' : 'Trial offer active', maxLines: 1, overflow: TextOverflow.ellipsis,
            style: GoogleFonts.poppins(fontSize: 12, fontWeight: FontWeight.w700, color: const Color(0xFF312E81)))),
        const SizedBox(width: 8),
        Text('ends in $_label', style: GoogleFonts.spaceGrotesk(fontSize: 12, fontWeight: FontWeight.w800, color: const Color(0xFF4338CA))),
      ]),
    );
  }
}

// ── Compare table ────────────────────────────────────────────────────────
