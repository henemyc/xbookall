import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';
import 'package:gymxbook/core/widgets/ui.dart';
import 'package:url_launcher/url_launcher.dart';
import '../models/paywall_data.dart';
import 'tier_emblem.dart';

/// Selection state shared between the paywall shell and the plan section.
class PaywallCtl {
  final PaywallData data;
  final PlanTier? tier;
  final int months;
  final ValueChanged<PlanTier> selectTier;
  final ValueChanged<int> selectMonths;
  const PaywallCtl({required this.data, required this.tier, required this.months, required this.selectTier, required this.selectMonths});

  bool isSelected(PlanTier t) => t.id == tier?.id;
  bool isCurrent(PlanTier t) => t.id == data.currentTierId;
  bool isPopular(PlanTier t) => t.code == 'silver' && !isCurrent(t);
}

// ── Period helpers ────────────────────────────────────────────────────────
String periodName(int m) => m == 1 ? 'Monthly' : m == 3 ? 'Quarterly' : m == 6 ? 'Half-yearly' : m == 12 ? 'Yearly' : '$m months';
String periodBilled(int m) => m == 1 ? 'billed monthly' : m == 12 ? 'billed yearly' : 'billed every $m months';

/// % saved vs paying month-by-month for the same tier (0 when unknown).
int savingsPct(PlanTier t, int months) {
  final monthly = t.priceFor(1);
  final p = t.priceFor(months);
  if (monthly == null || p == null || months <= 1 || monthly.price <= 0) return 0;
  final full = monthly.price * months;
  return (((full - p.price) / full) * 100).round().clamp(0, 99);
}

/// Best % saving across tiers for a period (for labels on the picker).
int bestSavings(PaywallData d, int months) {
  var best = 0;
  for (final t in d.tiers) {
    final s = savingsPct(t, months);
    if (s > best) best = s;
  }
  return best;
}

/// Segmented period picker: full names, "Save N%" under, equal widths.
class PeriodBar extends StatelessWidget {
  final PaywallCtl c;
  const PeriodBar({super.key, required this.c});

  @override
  Widget build(BuildContext context) {
    final tk = context.tokens;
    final ds = c.data.durations;
    if (ds.length <= 1) return const SizedBox.shrink();
    return Container(
      padding: const EdgeInsets.all(4),
      decoration: BoxDecoration(color: tk.surfaceAlt, borderRadius: BorderRadius.circular(14), border: Border.all(color: tk.border)),
      child: Row(
        children: ds.map((m) {
          final sel = m == c.months;
          final save = bestSavings(c.data, m);
          return Expanded(
            child: Pressable(
              radius: 11,
              onTap: () => c.selectMonths(m),
              child: AnimatedContainer(
                duration: const Duration(milliseconds: 160),
                padding: const EdgeInsets.symmetric(vertical: 8, horizontal: 2),
                decoration: BoxDecoration(
                  color: sel ? tk.surface : Colors.transparent,
                  borderRadius: BorderRadius.circular(11),
                  boxShadow: sel ? [BoxShadow(color: Colors.black.withOpacity(.08), blurRadius: 8, offset: const Offset(0, 2))] : null,
                ),
                child: Column(mainAxisSize: MainAxisSize.min, children: [
                  FittedBox(child: Text(periodName(m), style: GoogleFonts.poppins(fontSize: 12, fontWeight: FontWeight.w800, color: sel ? tk.text : tk.textSecondary))),
                  Text(save > 0 ? 'Save $save%' : ' ', maxLines: 1, style: GoogleFonts.poppins(fontSize: 9.5, fontWeight: FontWeight.w800, color: save > 0 ? AppTheme.success : Colors.transparent)),
                ]),
              ),
            ),
          );
        }).toList(),
      ),
    );
  }
}

/// Big ₹/mo, small "₹X billed yearly".
class PriceLine extends StatelessWidget {
  final PlanPrice? p;
  final int months;
  final Color color;
  final double size;
  const PriceLine({super.key, required this.p, required this.months, required this.color, this.size = 28});

  @override
  Widget build(BuildContext context) {
    final tk = context.tokens;
    if (p == null) return Text('Not available ${periodName(months).toLowerCase()}', style: GoogleFonts.poppins(fontSize: 12, color: tk.textTertiary));
    final perMo = p!.perMonth ?? (p!.price / months);
    final strikeMo = p!.hasTrialDiscount ? p!.original / months : null;
    return Column(crossAxisAlignment: CrossAxisAlignment.start, mainAxisSize: MainAxisSize.min, children: [
      Row(crossAxisAlignment: CrossAxisAlignment.end, children: [
        Flexible(
          child: FittedBox(
            fit: BoxFit.scaleDown,
            alignment: Alignment.centerLeft,
            child: Row(crossAxisAlignment: CrossAxisAlignment.end, children: [
              Text('₹${money(perMo.round())}', style: GoogleFonts.spaceGrotesk(fontSize: size, fontWeight: FontWeight.w900, color: p!.hasTrialDiscount ? const Color(0xFF059669) : color, height: 1)),
              Padding(padding: const EdgeInsets.only(bottom: 3, left: 3), child: Text('/mo', style: GoogleFonts.poppins(fontSize: size * .43, fontWeight: FontWeight.w600, color: tk.textTertiary))),
              if (strikeMo != null) ...[
                const SizedBox(width: 8),
                Padding(padding: const EdgeInsets.only(bottom: 3), child: Text('₹${money(strikeMo.round())}', style: GoogleFonts.spaceGrotesk(fontSize: size * .5, color: tk.textTertiary, decoration: TextDecoration.lineThrough))),
              ],
            ]),
          ),
        ),
      ]),
      const SizedBox(height: 3),
      Text(months == 1 ? periodBilled(1) : '₹${money(p!.price)} ${periodBilled(months)}', maxLines: 1, overflow: TextOverflow.ellipsis, style: GoogleFonts.poppins(fontSize: 11.5, color: tk.textSecondary)),
    ]);
  }
}

Widget featureRow(BuildContext context, PlanFeature f) {
  final tk = context.tokens;
  return Padding(
    padding: const EdgeInsets.only(bottom: 9),
    child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
      Padding(
        padding: const EdgeInsets.only(top: 1),
        child: Icon(f.included ? Icons.check_circle_rounded : Icons.cancel_rounded, size: 18, color: f.included ? AppTheme.success : tk.textTertiary.withOpacity(.45)),
      ),
      const SizedBox(width: 8),
      Expanded(child: Text(f.label, maxLines: 2, overflow: TextOverflow.ellipsis,
          style: GoogleFonts.poppins(fontSize: 13, fontWeight: FontWeight.w500, height: 1.3, color: f.included ? tk.text : tk.textTertiary, decoration: f.included ? null : TextDecoration.lineThrough))),
    ]),
  );
}

// ═════════════════════════════════════════════════════════════════════════
// Plan carousel — swipe between full plan cards; neighbours peek; the page
// in the centre IS the selected plan. Period picker above, dots below.
// ═════════════════════════════════════════════════════════════════════════
class PlanCarousel extends StatefulWidget {
  final PaywallCtl c;
  const PlanCarousel({super.key, required this.c});
  @override
  State<PlanCarousel> createState() => _PlanCarouselState();
}

class _PlanCarouselState extends State<PlanCarousel> {
  late final PageController _pc;
  static const _radius = 24.0;

  @override
  void initState() {
    super.initState();
    final idx = widget.c.data.tiers.indexWhere((t) => widget.c.isSelected(t));
    _pc = PageController(viewportFraction: .86, initialPage: idx < 0 ? 0 : idx);
  }

  @override
  void dispose() { _pc.dispose(); super.dispose(); }

  void _goTo(int i) => _pc.animateToPage(i, duration: const Duration(milliseconds: 260), curve: Curves.easeOutCubic);

  @override
  Widget build(BuildContext context) {
    final c = widget.c;
    final tk = context.tokens;
    final tiers = c.data.tiers;
    final maxFeatures = tiers.fold<int>(0, (m, t) => t.features.length > m ? t.features.length : m);
    final cardHeight = 236.0 + maxFeatures * 27.0;

    return Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
      Text('Pick a plan', style: context.typo.headlineSmall?.copyWith(fontWeight: FontWeight.w800)),
      const SizedBox(height: 2),
      Row(children: [
        Icon(Icons.swipe_rounded, size: 14, color: tk.textTertiary),
        const SizedBox(width: 4),
        Text('Swipe to compare plans', style: context.typo.bodySmall?.copyWith(color: tk.textTertiary)),
      ]),
      const SizedBox(height: 12),
      PeriodBar(c: c),
      const SizedBox(height: 14),
      SizedBox(
        height: cardHeight,
        child: PageView.builder(
          controller: _pc,
          itemCount: tiers.length,
          onPageChanged: (i) => c.selectTier(tiers[i]),
          itemBuilder: (_, i) => _card(context, tiers[i]),
        ),
      ),
      const SizedBox(height: 12),
      Row(mainAxisAlignment: MainAxisAlignment.center, children: tiers.asMap().entries.map((e) {
        final sel = c.isSelected(e.value);
        return Pressable(
          radius: 8,
          onTap: () => _goTo(e.key),
          child: AnimatedContainer(
            duration: const Duration(milliseconds: 200),
            margin: const EdgeInsets.symmetric(horizontal: 4, vertical: 6),
            width: sel ? 22 : 7, height: 7,
            decoration: BoxDecoration(color: sel ? TierEmblem.colorFor(e.value.code) : tk.border, borderRadius: BorderRadius.circular(4)),
          ),
        );
      }).toList()),
    ]);
  }

  Widget _card(BuildContext context, PlanTier t) {
    final c = widget.c;
    final tk = context.tokens;
    final sel = c.isSelected(t);
    final color = TierEmblem.colorFor(t.code);
    final p = t.priceFor(c.months);
    final label = c.isCurrent(t) ? 'YOUR CURRENT PLAN' : c.isPopular(t) ? 'MOST POPULAR' : null;
    final save = savingsPct(t, c.months);

    return AnimatedScale(
      duration: const Duration(milliseconds: 200),
      scale: sel ? 1 : .94,
      child: Container(
        margin: const EdgeInsets.symmetric(horizontal: 6),
        clipBehavior: Clip.antiAlias,
        // Fill + shadow behind; border painted ON TOP so the ribbon can't
        // bleed through the rounded corners (the "bronze corners" glitch).
        decoration: BoxDecoration(
          color: tk.surface,
          borderRadius: BorderRadius.circular(_radius),
          boxShadow: sel ? [BoxShadow(color: color.withOpacity(.2), blurRadius: 26, offset: const Offset(0, 12), spreadRadius: -6)] : null,
        ),
        foregroundDecoration: BoxDecoration(
          borderRadius: BorderRadius.circular(_radius),
          border: Border.all(color: sel ? color : tk.border, width: sel ? 2 : 1),
        ),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          // Ribbon: coloured strip only when there is a label; otherwise just
          // the same height so all cards line up.
          Container(
            width: double.infinity,
            height: 26,
            alignment: Alignment.center,
            color: label == null ? Colors.transparent : color,
            child: label == null
                ? null
                : Text(label, style: GoogleFonts.poppins(fontSize: 10, fontWeight: FontWeight.w900, color: Colors.white, letterSpacing: .8)),
          ),
          Expanded(
            child: Padding(
              padding: const EdgeInsets.fromLTRB(16, 8, 16, 16),
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Row(children: [
                  TierEmblem(code: t.code, size: 44),
                  const SizedBox(width: 12),
                  Expanded(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                    Text(t.name, maxLines: 1, overflow: TextOverflow.ellipsis, style: GoogleFonts.spaceGrotesk(fontSize: 20, fontWeight: FontWeight.w900, color: tk.text)),
                    if (t.tagline.isNotEmpty) Text(t.tagline, maxLines: 2, overflow: TextOverflow.ellipsis, style: GoogleFonts.poppins(fontSize: 11.5, color: tk.textSecondary, height: 1.3)),
                  ])),
                ]),
                const SizedBox(height: 14),
                if (t.comingSoon)
                  Text('Coming soon', style: GoogleFonts.spaceGrotesk(fontSize: 22, fontWeight: FontWeight.w900, color: tk.textTertiary))
                else
                  Row(crossAxisAlignment: CrossAxisAlignment.end, children: [
                    Expanded(child: PriceLine(p: p, months: c.months, color: color, size: 32)),
                    if (save > 0 && p != null) ...[
                      const SizedBox(width: 6),
                      StatusBadge('Save $save%', color: AppTheme.success),
                    ],
                  ]),
                const SizedBox(height: 14),
                Divider(height: 1, color: tk.border),
                const SizedBox(height: 12),
                Expanded(
                  child: ListView(
                    physics: const NeverScrollableScrollPhysics(),
                    padding: EdgeInsets.zero,
                    children: t.features.map((f) => featureRow(context, f)).toList(),
                  ),
                ),
              ]),
            ),
          ),
        ]),
      ),
    );
  }
}

// ═════════════════════════════════════════════════════════════════════════
// "Help me choose" — green WhatsApp card. Hidden when no support number.
// ═════════════════════════════════════════════════════════════════════════
class HelpChooseCard extends StatelessWidget {
  final PaywallData data;
  const HelpChooseCard({super.key, required this.data});

  static const _wa = Color(0xFF25D366);

  Future<void> _open(BuildContext context) async {
    var phone = data.supportPhone;
    if (phone.length == 10) phone = '91$phone';
    final plan = data.currentPlanName.isEmpty ? 'the free trial' : data.currentPlanName;
    final msg = 'Hi GymXBook team, I am on $plan. Please help me choose the best plan for my gym.';
    final uri = Uri.parse('https://wa.me/$phone?text=${Uri.encodeComponent(msg)}');
    try {
      final ok = await launchUrl(uri, mode: LaunchMode.externalApplication);
      if (!ok && context.mounted) Toast.error(context, 'Could not open WhatsApp');
    } catch (_) {
      if (context.mounted) Toast.error(context, 'Could not open WhatsApp');
    }
  }

  @override
  Widget build(BuildContext context) {
    if (data.supportPhone.isEmpty) return const SizedBox.shrink();
    final tk = context.tokens;
    return Pressable(
      radius: 18,
      onTap: () => _open(context),
      child: Container(
        padding: const EdgeInsets.all(14),
        decoration: BoxDecoration(
          borderRadius: BorderRadius.circular(18),
          gradient: const LinearGradient(colors: [Color(0xFF128C7E), _wa], begin: Alignment.centerLeft, end: Alignment.centerRight),
          boxShadow: [BoxShadow(color: _wa.withOpacity(.25), blurRadius: 18, offset: const Offset(0, 8), spreadRadius: -6)],
        ),
        child: Row(children: [
          Container(
            width: 44, height: 44,
            decoration: BoxDecoration(color: Colors.white.withOpacity(.18), borderRadius: BorderRadius.circular(13)),
            child: const Icon(Icons.chat_rounded, color: Colors.white, size: 24),
          ),
          const SizedBox(width: 12),
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text('Not sure which plan?', maxLines: 1, overflow: TextOverflow.ellipsis, style: GoogleFonts.poppins(fontSize: 14, fontWeight: FontWeight.w800, color: Colors.white)),
              const SizedBox(height: 2),
              Text('Chat on WhatsApp — we’ll help you pick the best plan for your gym', maxLines: 2, overflow: TextOverflow.ellipsis, style: GoogleFonts.poppins(fontSize: 11.5, color: Colors.white.withOpacity(.9), height: 1.3)),
            ]),
          ),
          const SizedBox(width: 6),
          const Icon(Icons.arrow_forward_ios_rounded, color: Colors.white, size: 16),
        ]),
      ),
    );
  }
}
