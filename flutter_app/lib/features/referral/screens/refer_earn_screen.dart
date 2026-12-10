import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_svg/flutter_svg.dart';
import 'package:share_plus/share_plus.dart';
import 'package:url_launcher/url_launcher.dart';
import 'package:gymxbook/core/widgets/ui.dart';
import 'package:gymxbook/features/auth/providers/auth_provider.dart';

/// Gym → Gym "Refer & Earn" (gym owner only).
///
/// Layout
///  1. Illustration (bare, on page bg) + headline
///  2. Dark "ticket" card: code, WhatsApp share
///  3. Stats strip
///  4. Referral track (game-style milestones)
///  5. Earn per plan (tier medals)
///  6. How it works (timeline)
///  7. Referral list
class ReferEarnScreen extends ConsumerStatefulWidget {
  const ReferEarnScreen({super.key});
  @override
  ConsumerState<ReferEarnScreen> createState() => _ReferEarnScreenState();
}

class _ReferEarnScreenState extends ConsumerState<ReferEarnScreen> {
  static const _illustration = 'assets/images/refer-and-earn.svg';
  static const _milestoneSteps = [1, 2, 3, 5, 10];

  Map<String, dynamic>? data;
  bool loading = true;
  String? error;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() { loading = true; error = null; });
    try {
      final d = await ref.read(apiClientProvider).getReferralSummary();
      if (mounted) setState(() { data = d; loading = false; });
    } catch (e) {
      if (mounted) setState(() { error = _msg(e, 'Could not load Refer & Earn'); loading = false; });
    }
  }

  String _msg(Object e, String fallback) {
    if (e is DioException) {
      final d = e.response?.data;
      if (d is Map && d['message'] is String && (d['message'] as String).isNotEmpty) return d['message'];
      if (e.message != null && e.message!.isNotEmpty) return e.message!;
    }
    return fallback;
  }

  // ── data helpers ─────────────────────────────────────────────────────
  String get _code => (data?['code'] ?? '').toString();
  String get _link => (data?['link'] ?? '').toString();
  String get _text {
    final s = (data?['share_text'] ?? '').toString();
    return s.isNotEmpty ? s : 'Join GymXBook with my code $_code: $_link';
  }
  Map<String, dynamic> get _stats => (data?['stats'] is Map) ? Map<String, dynamic>.from(data!['stats']) : <String, dynamic>{};
  int _stat(String k) => int.tryParse('${_stats[k] ?? 0}') ?? 0;
  List<Map<String, dynamic>> _list(String k) =>
      (data?[k] is List) ? List<Map<String, dynamic>>.from((data![k] as List).map((e) => Map<String, dynamic>.from(e))) : <Map<String, dynamic>>[];
  double get _mult => double.tryParse('${data?['yearly_multiplier'] ?? 1}') ?? 1;
  String get _multLabel => _mult == _mult.roundToDouble() ? '${_mult.toInt()}' : '$_mult';

  // ── actions ──────────────────────────────────────────────────────────
  Future<void> _copy() async {
    if (_code.isEmpty) return;
    await Clipboard.setData(ClipboardData(text: _code));
    HapticFeedback.lightImpact();
    if (mounted) Toast.success(context, 'Code copied');
  }

  /// Single share action → system share sheet (WhatsApp, WhatsApp Business, SMS, etc.).
  Future<void> _share() async {
    if (_code.isEmpty) return;
    await Share.share(_text, subject: 'Join GymXBook');
  }

  // ─────────────────────────────────────────────────────────────────────
  @override
  Widget build(BuildContext context) {
    final t = context.tokens;
    return Scaffold(
      backgroundColor: t.bg,
      appBar: AppBar(title: const Text('Refer & Earn'), centerTitle: true),
      body: loading
          ? _skeleton(context)
          : error != null
              ? ErrorRetry(message: error!, onRetry: _load)
              : (data?['enabled'] == false)
                  ? const EmptyState(icon: Icons.card_giftcard_rounded, title: 'Refer & Earn is paused', subtitle: 'The referral programme is not active right now.')
                  : RefreshIndicator(
                      onRefresh: _load,
                      child: ListView(
                        physics: const AlwaysScrollableScrollPhysics(parent: BouncingScrollPhysics()),
                        padding: const EdgeInsets.fromLTRB(18, 0, 18, 40),
                        children: [
                          FadeInUp(child: _hero(context)),
                          const SizedBox(height: 22),
                          FadeInUp(delayMs: 60, child: _ticket(context)),
                          const SizedBox(height: 14),
                          FadeInUp(delayMs: 120, child: _statsStrip(context)),
                          const SizedBox(height: 26),
                          _title(context, 'Referral track', trailing: '${_stat('rewarded')} rewarded'),
                          FadeInUp(delayMs: 180, child: _trackCard(context)),
                          const SizedBox(height: 26),
                          _title(context, 'What you earn'),
                          FadeInUp(delayMs: 240, child: _earnCard(context)),
                          FadeInUp(delayMs: 270, child: _upgradeNudge(context)),
                          const SizedBox(height: 26),
                          _title(context, 'How it works'),
                          FadeInUp(delayMs: 300, child: _howCard(context)),
                          const SizedBox(height: 26),
                          _title(context, 'Your referrals', trailing: '${_list('referrals').length}'),
                          FadeInUp(delayMs: 360, child: _referrals(context)),
                        ],
                      ),
                    ),
    );
  }

  Widget _title(BuildContext context, String s, {String? trailing}) {
    final t = context.tokens;
    return Padding(
      padding: const EdgeInsets.fromLTRB(4, 0, 4, 12),
      child: Row(children: [
        Text(s, style: context.typo.titleMedium?.copyWith(fontWeight: FontWeight.w800)),
        const Spacer(),
        if (trailing != null) Text(trailing, style: context.typo.labelMedium?.copyWith(color: t.textTertiary, fontWeight: FontWeight.w600)),
      ]),
    );
  }

  /// Loading state mirrors the real layout: illustration → headline → code ticket → stats → track → list.
  Widget _skeleton(BuildContext context) {
    Widget card(double h, {Widget? child}) => SurfaceCard(padding: const EdgeInsets.all(16), child: SizedBox(height: h, child: child));
    return ListView(
      physics: const NeverScrollableScrollPhysics(),
      padding: const EdgeInsets.fromLTRB(18, 0, 18, 40),
      children: [
        // hero illustration + headline + subline
        const Center(child: ShimmerBox(width: 220, height: 200, radius: 100)),
        const SizedBox(height: 16),
        const Center(child: ShimmerBox(width: 240, height: 22, radius: 8)),
        const SizedBox(height: 10),
        const Center(child: ShimmerBox(width: 300, height: 13, radius: 6)),
        const SizedBox(height: 6),
        const Center(child: ShimmerBox(width: 200, height: 13, radius: 6)),
        const SizedBox(height: 22),
        // code ticket + share button
        card(96, child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: const [
          ShimmerBox(width: 110, height: 11),
          SizedBox(height: 10),
          ShimmerBox(width: 180, height: 30, radius: 10),
          SizedBox(height: 12),
          ShimmerBox(width: double.infinity, height: 14, radius: 7),
        ])),
        const SizedBox(height: 12),
        const ShimmerBox(width: double.infinity, height: 52, radius: 16),
        const SizedBox(height: 14),
        // stats strip (4 cells)
        card(58, child: Row(children: List.generate(4, (i) => Expanded(child: Column(mainAxisAlignment: MainAxisAlignment.center, children: const [
          ShimmerBox(width: 34, height: 20, radius: 6),
          SizedBox(height: 8),
          ShimmerBox(width: 48, height: 10, radius: 5),
        ]))))),
        const SizedBox(height: 26),
        // section title + track card
        const ShimmerBox(width: 130, height: 16, radius: 6),
        const SizedBox(height: 12),
        card(90, child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          const ShimmerBox(width: double.infinity, height: 8, radius: 4),
          const SizedBox(height: 18),
          Row(mainAxisAlignment: MainAxisAlignment.spaceBetween, children: List.generate(4, (_) => const ShimmerBox(width: 40, height: 40, radius: 20))),
        ])),
        const SizedBox(height: 26),
        // what you earn (3 rows)
        const ShimmerBox(width: 120, height: 16, radius: 6),
        const SizedBox(height: 12),
        card(150, child: Column(children: List.generate(3, (i) => Padding(
          padding: EdgeInsets.only(bottom: i == 2 ? 0 : 18),
          child: Row(children: const [
            ShimmerBox(width: 36, height: 36, radius: 12),
            SizedBox(width: 12),
            Expanded(child: ShimmerBox(height: 13)),
            SizedBox(width: 12),
            ShimmerBox(width: 64, height: 24, radius: 12),
          ]),
        )))),
        const SizedBox(height: 26),
        // referrals list
        const ShimmerBox(width: 120, height: 16, radius: 6),
        const SizedBox(height: 12),
        card(130, child: Column(children: List.generate(2, (i) => Padding(
          padding: EdgeInsets.only(bottom: i == 1 ? 0 : 20),
          child: Row(children: const [
            ShimmerBox(width: 42, height: 42, radius: 21),
            SizedBox(width: 12),
            Expanded(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              ShimmerBox(width: 140, height: 13),
              SizedBox(height: 7),
              ShimmerBox(width: 190, height: 11),
            ])),
            ShimmerBox(width: 70, height: 26, radius: 13),
          ]),
        )))),
      ],
    );
  }

  // ── 1. Hero ──────────────────────────────────────────────────────────
  Widget _hero(BuildContext context) {
    final t = context.tokens;
    final bonus = (data?['referred_bonus_days'] ?? 0).toString();
    return Column(children: [
      SizedBox(
        height: 280,
        width: double.infinity,
        child: SvgPicture.asset(_illustration, fit: BoxFit.contain, alignment: Alignment.center,
            placeholderBuilder: (_) => const Icon(Icons.card_giftcard_rounded, color: AppTheme.brand, size: 96)),
      ),
      const SizedBox(height: 10),
      Text('Invite gym owners.\nEarn free subscription days.',
          textAlign: TextAlign.center,
          style: context.typo.headlineSmall?.copyWith(fontWeight: FontWeight.w800, height: 1.2, letterSpacing: -0.3)),
      const SizedBox(height: 8),
      Text('You earn when they buy their first plan · they get +$bonus days',
          textAlign: TextAlign.center, style: context.typo.bodySmall?.copyWith(color: t.textSecondary)),
    ]);
  }

  // ── 2. Dark ticket with code + WhatsApp ──────────────────────────────
  Widget _ticket(BuildContext context) {
    final pending = int.tryParse((data?['pending_credit_days'] ?? 0).toString()) ?? 0;
    return ClipRRect(
      borderRadius: BorderRadius.circular(24),
      child: Container(
        decoration: const BoxDecoration(gradient: AppTheme.darkHeroGradient),
        child: Stack(children: [
          // warm glow top-right
          Positioned(
            right: -60, top: -60,
            child: Container(
              width: 200, height: 200,
              decoration: BoxDecoration(
                shape: BoxShape.circle,
                gradient: RadialGradient(colors: [AppTheme.brand.withOpacity(0.45), AppTheme.brand.withOpacity(0)]),
              ),
            ),
          ),
          Positioned(right: 18, top: 16, child: Icon(Icons.card_giftcard_rounded, color: Colors.white.withOpacity(0.10), size: 84)),
          Padding(
            padding: const EdgeInsets.fromLTRB(20, 20, 20, 18),
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text('YOUR REFERRAL CODE', style: context.typo.labelSmall?.copyWith(color: Colors.white.withOpacity(0.55), letterSpacing: 1.6, fontWeight: FontWeight.w700)),
              const SizedBox(height: 10),
              Pressable(
                onTap: _copy,
                radius: 14,
                child: Container(
                  padding: const EdgeInsets.symmetric(vertical: 12, horizontal: 16),
                  decoration: BoxDecoration(
                    color: Colors.white.withOpacity(0.06),
                    borderRadius: BorderRadius.circular(14),
                    border: Border.all(color: Colors.white.withOpacity(0.12)),
                  ),
                  child: Row(children: [
                    Expanded(
                      child: Text(_code.isEmpty ? '——' : _code,
                          style: context.typo.headlineMedium?.copyWith(color: Colors.white, fontWeight: FontWeight.w900, letterSpacing: 5)),
                    ),
                    Container(
                      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
                      decoration: BoxDecoration(color: Colors.white.withOpacity(0.12), borderRadius: BorderRadius.circular(10)),
                      child: const Row(mainAxisSize: MainAxisSize.min, children: [
                        Icon(Icons.copy_rounded, color: Colors.white, size: 15),
                        SizedBox(width: 6),
                        Text('Copy', style: TextStyle(color: Colors.white, fontWeight: FontWeight.w700, fontSize: 12.5)),
                      ]),
                    ),
                  ]),
                ),
              ),
              const SizedBox(height: 14),
              FireButton(
                label: 'Invite gym owners',
                icon: Icons.share_rounded,
                onPressed: _code.isEmpty ? null : _share,
              ),
              if (pending > 0) ...[
                const SizedBox(height: 14),
                Row(children: [
                  const Icon(Icons.savings_rounded, color: AppTheme.brandAmber, size: 16),
                  const SizedBox(width: 8),
                  Expanded(child: Text('$pending days saved · added on your next plan purchase', style: context.typo.bodySmall?.copyWith(color: Colors.white.withOpacity(0.85)))),
                ]),
              ],
            ]),
          ),
        ]),
      ),
    );
  }

  // ── 3. Stats strip ───────────────────────────────────────────────────
  Widget _statsStrip(BuildContext context) {
    final t = context.tokens;
    Widget cell(String v, String l, IconData i, Color c) => Expanded(
          child: Column(children: [
            Icon(i, size: 18, color: c),
            const SizedBox(height: 6),
            Text(v, style: context.typo.titleLarge?.copyWith(fontWeight: FontWeight.w800)),
            Text(l, style: context.typo.labelSmall?.copyWith(color: t.textSecondary)),
          ]),
        );
    Widget sep() => Container(width: 1, height: 44, color: t.border);
    return SurfaceCard(
      radius: 20,
      padding: const EdgeInsets.symmetric(vertical: 16),
      child: Row(children: [
        cell('${_stat('invited')}', 'Invited', Icons.group_add_rounded, AppTheme.info),
        sep(),
        cell('${_stat('pending')}', 'Pending', Icons.hourglass_top_rounded, AppTheme.warning),
        sep(),
        cell('${_stat('days_earned')}', 'Days earned', Icons.event_available_rounded, AppTheme.success),
      ]),
    );
  }

  // ── 4. Referral track (game style) ───────────────────────────────────
  Widget _trackCard(BuildContext context) {
    final t = context.tokens;
    final done = _stat('rewarded');

    double progress;
    if (done <= 0) {
      progress = 0;
    } else if (done >= _milestoneSteps.last) {
      progress = 1;
    } else {
      int i = 0;
      while (i < _milestoneSteps.length - 1 && done >= _milestoneSteps[i + 1]) i++;
      final a = _milestoneSteps[i], b = _milestoneSteps[i + 1];
      progress = (i + (done - a) / (b - a)) / (_milestoneSteps.length - 1);
    }
    final next = _milestoneSteps.firstWhere((m) => m > done, orElse: () => -1);
    final headline = done <= 0
        ? 'Your first paid referral lights up the track'
        : next == -1
            ? 'Legend! You\'ve completed the track 🏆'
            : '${next - done} more to reach $next referrals';

    return SurfaceCard(
      radius: 22,
      padding: const EdgeInsets.fromLTRB(18, 18, 18, 16),
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Row(children: [
          Container(
            padding: const EdgeInsets.all(8),
            decoration: BoxDecoration(color: AppTheme.brand.withOpacity(0.12), borderRadius: BorderRadius.circular(10)),
            child: const Icon(Icons.flag_rounded, color: AppTheme.brand, size: 18),
          ),
          const SizedBox(width: 10),
          Expanded(child: Text(headline, style: context.typo.titleSmall?.copyWith(fontWeight: FontWeight.w700))),
        ]),
        const SizedBox(height: 22),
        LayoutBuilder(builder: (context, c) {
          const node = 36.0;
          final trackW = c.maxWidth - node;
          return SizedBox(
            height: node + 30,
            child: Stack(children: [
              Positioned(
                left: node / 2, top: node / 2 - 4, width: trackW, height: 8,
                child: Container(decoration: BoxDecoration(color: t.surfaceAlt, borderRadius: BorderRadius.circular(4), border: Border.all(color: t.border))),
              ),
              Positioned(
                left: node / 2, top: node / 2 - 4, height: 8,
                child: TweenAnimationBuilder<double>(
                  tween: Tween(begin: 0, end: progress),
                  duration: const Duration(milliseconds: 900),
                  curve: Curves.easeOutCubic,
                  builder: (_, v, __) => Container(
                    width: trackW * v,
                    decoration: BoxDecoration(
                      gradient: AppTheme.fireGradient,
                      borderRadius: BorderRadius.circular(4),
                      boxShadow: v > 0 ? [BoxShadow(color: AppTheme.brand.withOpacity(0.45), blurRadius: 10)] : null,
                    ),
                  ),
                ),
              ),
              for (var i = 0; i < _milestoneSteps.length; i++)
                Positioned(
                  left: (trackW / (_milestoneSteps.length - 1)) * i,
                  top: 0,
                  child: _node(context, _milestoneSteps[i], done, node),
                ),
            ]),
          );
        }),
      ]),
    );
  }

  Widget _node(BuildContext context, int m, int done, double size) {
    final t = context.tokens;
    final reached = done >= m;
    final isNext = !reached && (_milestoneSteps.firstWhere((x) => x > done, orElse: () => -1) == m);
    final last = m == _milestoneSteps.last;
    return SizedBox(
      width: size,
      child: Column(children: [
        AnimatedContainer(
          duration: const Duration(milliseconds: 400),
          width: size, height: size,
          decoration: BoxDecoration(
            shape: BoxShape.circle,
            gradient: reached ? (last ? AppTheme.amberGradient : AppTheme.fireGradient) : null,
            color: reached ? null : t.surface,
            border: Border.all(color: reached ? Colors.transparent : (isNext ? AppTheme.brand : t.border), width: isNext ? 2 : 1.5),
            boxShadow: isNext ? [BoxShadow(color: AppTheme.brand.withOpacity(0.35), blurRadius: 12, spreadRadius: 1)] : null,
          ),
          child: reached
              ? Icon(last ? Icons.emoji_events_rounded : Icons.check_rounded, color: Colors.white, size: 18)
              : Icon(last ? Icons.emoji_events_outlined : Icons.lock_outline_rounded, size: 15, color: isNext ? AppTheme.brand : t.textTertiary),
        ),
        const SizedBox(height: 6),
        Text('$m', style: context.typo.labelMedium?.copyWith(fontWeight: FontWeight.w800, color: reached || isNext ? t.text : t.textTertiary)),
        Text(m == 1 ? 'refer' : 'refers', style: context.typo.labelSmall?.copyWith(fontSize: 10, color: t.textTertiary)),
      ]),
    );
  }

  // ── 5. Earn per plan (tier medals) ───────────────────────────────────
  Widget _earnCard(BuildContext context) {
    final t = context.tokens;
    final rows = _list('how_it_works');
    final myTier = (data?['my_tier'] ?? '').toString();

    Color tierColor(String c) => switch (c.toLowerCase()) {
          'gold' => const Color(0xFFF5B301),
          'silver' => const Color(0xFF9CA3AF),
          _ => const Color(0xFFCD7F32),
        };

    return SurfaceCard(
      radius: 22,
      padding: const EdgeInsets.fromLTRB(16, 18, 16, 14),
      child: Column(children: [
        if (rows.isEmpty)
          Text('Days are added to your subscription when a referred gym buys a plan.', style: context.typo.bodySmall?.copyWith(color: t.textSecondary))
        else
          Row(
            children: [
              for (var i = 0; i < rows.length; i++) ...[
                Expanded(
                  child: Column(children: [
                    Container(
                      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                      decoration: BoxDecoration(
                        color: tierColor('${rows[i]['tier_code']}').withOpacity(0.14),
                        borderRadius: BorderRadius.circular(20),
                      ),
                      child: Text('${rows[i]['tier_name']}',
                          style: context.typo.labelMedium?.copyWith(color: tierColor('${rows[i]['tier_code']}'), fontWeight: FontWeight.w800)),
                    ),
                    const SizedBox(height: 10),
                    Text('+${rows[i]['days']}', style: context.typo.headlineSmall?.copyWith(fontWeight: FontWeight.w900, color: AppTheme.brand, height: 1)),
                    Text('days', style: context.typo.labelSmall?.copyWith(color: t.textTertiary)),
                  ]),
                ),
                if (i < rows.length - 1) Container(width: 1, height: 60, color: t.border),
              ],
            ],
          ),
        const SizedBox(height: 14),
        Container(
          width: double.infinity,
          padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
          decoration: BoxDecoration(color: t.surfaceAlt, borderRadius: BorderRadius.circular(12)),
          child: Row(children: [
            const Icon(Icons.info_outline_rounded, size: 15, color: AppTheme.brand),
            const SizedBox(width: 8),
            Expanded(
              child: Text(
                'Based on the plan your friend buys${myTier.isEmpty ? '' : ' while you\'re on ${myTier[0].toUpperCase()}${myTier.substring(1)}'}.'
                '${_mult > 1 ? ' Yearly plans pay ×$_multLabel.' : ''}',
                style: context.typo.labelSmall?.copyWith(color: t.textSecondary, height: 1.4),
              ),
            ),
          ]),
        ),
      ]),
    );
  }

  // ── 6. How it works (timeline) ───────────────────────────────────────
  Widget _howCard(BuildContext context) {
    final steps = [
      (Icons.send_rounded, 'Share your code', 'Send it to a gym owner you know.'),
      (Icons.app_registration_rounded, 'They sign up with it', 'Entered once during registration.'),
      (Icons.workspace_premium_rounded, 'They buy a plan — you earn', 'Days land in your subscription instantly.'),
    ];
    final t = context.tokens;
    return SurfaceCard(
      radius: 22,
      padding: const EdgeInsets.fromLTRB(18, 18, 18, 6),
      child: Column(children: [
        for (var i = 0; i < steps.length; i++)
          IntrinsicHeight(
            child: Row(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
              Column(children: [
                Container(
                  width: 36, height: 36,
                  decoration: BoxDecoration(color: AppTheme.brand.withOpacity(0.12), borderRadius: BorderRadius.circular(12)),
                  child: Icon(steps[i].$1, size: 18, color: AppTheme.brand),
                ),
                if (i < steps.length - 1) Expanded(child: Container(width: 2, margin: const EdgeInsets.symmetric(vertical: 4), color: t.border)),
              ]),
              const SizedBox(width: 14),
              Expanded(
                child: Padding(
                  padding: EdgeInsets.only(bottom: i < steps.length - 1 ? 18 : 12, top: 2),
                  child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                    Text(steps[i].$2, style: context.typo.titleSmall?.copyWith(fontWeight: FontWeight.w700)),
                    const SizedBox(height: 2),
                    Text(steps[i].$3, style: context.typo.bodySmall?.copyWith(color: t.textSecondary)),
                  ]),
                ),
              ),
            ]),
          ),
      ]),
    );
  }

  // ── 7. Referrals ─────────────────────────────────────────────────────
  Widget _referrals(BuildContext context) {
    final t = context.tokens;
    final list = _list('referrals');
    if (list.isEmpty) {
      return SurfaceCard(
        radius: 22,
        padding: const EdgeInsets.all(22),
        child: Column(children: [
          Icon(Icons.people_outline_rounded, size: 36, color: t.textTertiary),
          const SizedBox(height: 10),
          Text('No referrals yet', style: context.typo.titleSmall?.copyWith(fontWeight: FontWeight.w700)),
          const SizedBox(height: 4),
          Text('Share your code — the first one is the hardest.', style: context.typo.bodySmall?.copyWith(color: t.textSecondary)),
        ]),
      );
    }
    return SurfaceCard(
      radius: 22,
      padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 6),
      child: Column(children: [
        for (var i = 0; i < list.length; i++) ...[
          _referralRow(context, list[i]),
          if (i < list.length - 1) Divider(height: 1, color: t.border),
        ],
      ]),
    );
  }

  Widget _referralRow(BuildContext context, Map<String, dynamic> r) {
    final t = context.tokens;
    final status = (r['status'] ?? 'pending').toString();
    final rewarded = status == 'rewarded';
    final revoked = status == 'revoked';
    final days = int.tryParse('${r['reward_days'] ?? 0}') ?? 0;
    final tier = (r['purchased_tier'] ?? '').toString();
    final sub = rewarded
        ? 'Bought ${tier.isEmpty ? 'a plan' : tier[0].toUpperCase() + tier.substring(1)}${r['applied'] == false ? ' · saved for later' : ''}'
        : revoked
            ? 'Cancelled'
            : 'Joined ${r['joined_at'] ?? ''} · waiting for first plan';
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 12),
      child: Row(children: [
        GxAvatar(name: (r['gym_name'] ?? 'G').toString(), size: 42),
        const SizedBox(width: 12),
        Expanded(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Text((r['gym_name'] ?? 'Gym').toString(), maxLines: 1, overflow: TextOverflow.ellipsis, style: context.typo.titleSmall?.copyWith(fontWeight: FontWeight.w700)),
          const SizedBox(height: 2),
          Text(sub, maxLines: 1, overflow: TextOverflow.ellipsis, style: context.typo.bodySmall?.copyWith(color: t.textSecondary)),
        ])),
        const SizedBox(width: 10),
        if (rewarded)
          Container(
            padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
            decoration: BoxDecoration(color: AppTheme.success.withOpacity(0.12), borderRadius: BorderRadius.circular(20)),
            child: Text('+$days days', style: context.typo.labelMedium?.copyWith(color: AppTheme.success, fontWeight: FontWeight.w800)),
          )
        else if (revoked)
          StatusBadge('Revoked', color: AppTheme.danger)
        else if ((r['phone'] ?? '').toString().isNotEmpty)
          // Pending + we have their number → let the referrer nudge them on WhatsApp
          Material(
            color: const Color(0xFF25D366).withOpacity(0.12),
            borderRadius: BorderRadius.circular(20),
            child: InkWell(
              borderRadius: BorderRadius.circular(20),
              onTap: () => _remind(r),
              child: Padding(
                padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 7),
                child: Row(mainAxisSize: MainAxisSize.min, children: [
                  const Icon(Icons.chat_rounded, size: 14, color: Color(0xFF128C7E)),
                  const SizedBox(width: 5),
                  Text('Remind', style: context.typo.labelMedium?.copyWith(color: const Color(0xFF128C7E), fontWeight: FontWeight.w800)),
                ]),
              ),
            ),
          )
        else
          StatusBadge('Pending', color: AppTheme.warning),
      ]),
    );
  }

  Future<void> _remind(Map<String, dynamic> r) async {
    HapticFeedback.selectionClick();
    var phone = (r['phone'] ?? '').toString().replaceAll(RegExp(r'\D'), '');
    if (phone.length == 10) phone = '91$phone';
    final text = (r['remind_text'] ?? 'Hi! Did you get a chance to try GymXBook? Activate any plan to get your bonus days.').toString();
    final uri = Uri.parse('https://wa.me/$phone?text=${Uri.encodeComponent(text)}');
    try {
      final ok = await launchUrl(uri, mode: LaunchMode.externalApplication);
      if (!ok && mounted) Toast.error(context, 'Could not open WhatsApp');
    } catch (_) {
      if (mounted) Toast.error(context, 'Could not open WhatsApp');
    }
  }

  /// "On Gold you'd earn 60 days per referral instead of 30" — only when a higher plan pays more.
  Widget _upgradeNudge(BuildContext context) {
    final n = data?['upgrade_nudge'];
    if (n is! Map) return const SizedBox.shrink();
    final t = context.tokens;
    return Padding(
      padding: const EdgeInsets.only(top: 12),
      child: Container(
        padding: const EdgeInsets.all(14),
        decoration: BoxDecoration(
          color: AppTheme.brand.withOpacity(0.08),
          borderRadius: BorderRadius.circular(16),
          border: Border.all(color: AppTheme.brand.withOpacity(0.25)),
        ),
        child: Row(children: [
          const Icon(Icons.workspace_premium_rounded, color: AppTheme.brand),
          const SizedBox(width: 12),
          Expanded(child: RichText(text: TextSpan(style: context.typo.bodySmall?.copyWith(color: t.textSecondary, height: 1.35), children: [
            const TextSpan(text: 'Earn more per referral: on '),
            TextSpan(text: '${n['tier_name']}', style: TextStyle(color: t.text, fontWeight: FontWeight.w800)),
            TextSpan(text: ' you get up to '),
            TextSpan(text: '${n['days_after']} days', style: const TextStyle(color: AppTheme.brand, fontWeight: FontWeight.w800)),
            TextSpan(text: ' per referral instead of ${n['days_now']}.'),
          ]))),
        ]),
      ),
    );
  }
}
