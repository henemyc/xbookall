import 'dart:async';
import 'package:flutter/cupertino.dart';
import 'package:flutter/foundation.dart' show defaultTargetPlatform, TargetPlatform;
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:google_fonts/google_fonts.dart';
import 'package:gymxbook/core/widgets/ui.dart';
import 'package:gymxbook/core/api/api_client.dart';
import 'package:gymxbook/features/auth/providers/auth_provider.dart';
import 'package:gymxbook/core/providers/nav_provider.dart';
import 'package:gymxbook/features/members/screens/member_detail_screen.dart';
import 'package:gymxbook/features/members/providers/members_provider.dart';
import 'package:gymxbook/features/members/screens/add_member_screen.dart';
import 'package:gymxbook/features/subscription/screens/subscription_screen.dart';
import 'package:gymxbook/core/utils/date_formatter.dart';
import 'package:url_launcher/url_launcher.dart';
import 'package:gymxbook/features/dashboard/widgets/hero_slider.dart';
import 'package:gymxbook/features/referral/screens/refer_earn_screen.dart';
import 'package:gymxbook/features/trial/trial_provider.dart';
import 'package:gymxbook/features/trial/widgets/trial_progress_card.dart';
import 'package:gymxbook/features/trial/widgets/trial_readonly_banner.dart';

// Dashboard member filters support Expired Members View All.
class DashboardScreen extends ConsumerStatefulWidget {
  const DashboardScreen({super.key});
  @override
  ConsumerState<DashboardScreen> createState() => _DashboardScreenState();
}

/// Which flavour of member row the dashboard list is rendering.
enum _RowKind { expiring, expired, recent }

class _DashboardScreenState extends ConsumerState<DashboardScreen> {
  Map<String, dynamic>? data;
  bool loading = true;
  String? error;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    if (mounted) setState(() { loading = true; error = null; });
    try {
      final res = await ref.read(apiClientProvider).dashboard();
      if (mounted) setState(() { data = res; loading = false; });
      ref.read(trialProvider.notifier).load(); // Task 59: refresh checklist / phase
    } catch (e) {
      if (mounted) setState(() { error = e.toString(); loading = false; });
    }
  }

  Future<void> _refresh() async {
    try {
      final res = await ref.read(apiClientProvider).dashboard();
      if (mounted) setState(() { data = res; error = null; });
      ref.read(trialProvider.notifier).load();
    } catch (_) {}
  }

  // ── Hero banners (Super Admin → Banners) ───────────────────────────
  List<HeroBanner> get _banners {
    final raw = data?['banners'];
    if (raw is! List) return const [];
    return raw.whereType<Map>().map((m) => HeroBanner.fromMap(Map<String, dynamic>.from(m))).where((b) => b.id > 0).toList();
  }

  void _bannerEvent(HeroBanner b, String event) {
    // fire-and-forget; aggregated per day on the server
    ref.read(apiClientProvider).postV1('/banners/${b.id}/event', data: {'event': event}).catchError((_) => null);
  }

  Future<void> _openBanner(HeroBanner b) async {
    _bannerEvent(b, 'tap');
    final v = (b.actionValue ?? '').trim();
    if (b.actionType == 'url') {
      final uri = Uri.tryParse(v);
      if (uri != null) {
        try { await launchUrl(uri, mode: LaunchMode.externalApplication); } catch (_) {}
      }
      return;
    }
    if (b.actionType != 'route' || !mounted) return;
    // In-app routes (must stay in sync with AppBanner::ROUTES on the server)
    const navIndex = {'/members': 1, '/attendance': 2, '/reports': 3, '/settings': 14, '/whatsapp': 14, '/enquiries': 17};
    switch (v) {
      case '/subscription':
        Navigator.push(context, MaterialPageRoute(builder: (_) => const SubscriptionScreen()));
        break;
      case '/refer-earn':
        Navigator.push(context, MaterialPageRoute(builder: (_) => const ReferEarnScreen()));
        break;
      default:
        final idx = navIndex[v];
        if (idx != null) ref.read(navIndexProvider.notifier).state = idx;
    }
  }

  String _greeting() {
    final h = DateTime.now().hour;
    if (h < 12) return 'Good morning';
    if (h < 17) return 'Good afternoon';
    return 'Good evening';
  }

  int _asInt(dynamic v) {
    if (v == null) return 0;
    if (v is num) return v.toInt();
    return int.tryParse(v.toString()) ?? 0;
  }

  Widget? _setupCta(Map stats) {
    final planCountRaw = stats['plans'];
    final hasPlanCount = planCountRaw != null;
    final planCount = _asInt(planCountRaw);
    final memberCount = _asInt(stats['members']);

    if (hasPlanCount && planCount <= 0) {
      return _ctaBanner(
        icon: Icons.card_membership_rounded,
        message: 'No membership plan created yet. Create a plan to set pricing and start adding members.',
        buttonLabel: 'Add Plan',
        onPressed: () => ref.read(navIndexProvider.notifier).state = 6,
      );
    }
    if (memberCount <= 0) {
      return _ctaBanner(
        icon: Icons.person_add_rounded,
        message: 'No members added yet. Add your first member to start managing your gym.',
        buttonLabel: 'Add Member',
        onPressed: () async {
          final created = await Navigator.push(context, MaterialPageRoute(builder: (_) => const AddMemberScreen()));
          if (created == true) _load();
        },
      );
    }
    return null;
  }

  Widget _ctaBanner({required IconData icon, required String message, required String buttonLabel, required VoidCallback onPressed}) {
    return Container(
      margin: const EdgeInsets.fromLTRB(16, 4, 16, 10),
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        gradient: AppTheme.fireGradient,
        borderRadius: BorderRadius.circular(18),
        boxShadow: [BoxShadow(color: AppTheme.brand.withOpacity(.28), blurRadius: 16, offset: const Offset(0, 8))],
      ),
      child: Row(children: [
        Container(width: 40, height: 40, decoration: BoxDecoration(color: Colors.white.withOpacity(.2), borderRadius: BorderRadius.circular(12)), child: Icon(icon, color: Colors.white, size: 20)),
        const SizedBox(width: 12),
        Expanded(child: Text(message, style: context.typo.bodySmall?.copyWith(color: Colors.white, height: 1.4))),
        const SizedBox(width: 10),
        Pressable(radius: 12, onTap: onPressed, child: Container(
          padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 11),
          decoration: BoxDecoration(color: Colors.white, borderRadius: BorderRadius.circular(12)),
          child: Text(buttonLabel, style: context.typo.labelLarge?.copyWith(color: AppTheme.brandDeep, fontWeight: FontWeight.w800)),
        )),
      ]),
    );
  }

  /// True while the gym is in grace / view-only / locked — the renew banner
  /// replaces the greeting hero so there is never two banners stacked.
  bool get _planNeedsAttention {
    final t = ref.watch(trialProvider);
    return t.loaded && (t.isPaused || t.isGrace);
  }

  @override
  Widget build(BuildContext context) {
    if (loading) return const _DashboardSkeleton();
    if (error != null) return ErrorRetry(message: 'Could not load your dashboard.', onRetry: _load);

    final auth = ref.watch(authProvider);
    final stats = data!['stats'] ?? {};
    final showRevenueExpenseCard = data!['show_revenue_expense_card'] == true;
    final tier = auth.user?['current_tier'];
    final tierCode = tier is Map ? (tier['code'] ?? '').toString().toLowerCase() : '';
    final isBronze = tierCode == 'bronze';

    final name = (auth.user?['name'] ?? 'there').toString().split(' ').first;
    final setupCta = _setupCta(stats);

    return Column(
      children: [
        Expanded(
          child: CustomScrollView(
      physics: const BouncingScrollPhysics(parent: AlwaysScrollableScrollPhysics()),
      slivers: [
        CupertinoSliverRefreshControl(
          onRefresh: _refresh,
          builder: (context, refreshState, pulledExtent, refreshTriggerPullDistance, refreshIndicatorExtent) {
            return Center(
              child: Opacity(
                opacity: (pulledExtent / refreshTriggerPullDistance).clamp(0.0, 1.0).toDouble(),
                child: CupertinoActivityIndicator(color: AppTheme.brand),
              ),
            );
          },
        ),
        SliverPadding(
          padding: EdgeInsets.fromLTRB(16, 4, 16, context.navSpace + 16),
          sliver: SliverList(
            delegate: SliverChildListDelegate([

          // ── Top of page: exactly ONE hero.
          //    Plan paused / grace  → the renew banner only (no "running smoothly",
          //    no promo slider — nothing should compete with "Renew now").
          //    Otherwise            → greeting / trial offer + Super-Admin banners.
          if (_planNeedsAttention)
            const TrialReadOnlyBanner(margin: EdgeInsets.zero)
          else
            FadeInUp(
              child: HeroSlider(
                firstSlide: _heroCard(name, data?['trial_offer'] as Map<String, dynamic>?),
                banners: _banners,
                onTap: _openBanner,
                onImpression: (b) => _bannerEvent(b, 'impression'),
              ),
            ),
          // ── Guided trial (Task 59): activation checklist (hides itself when paused) ──
          const TrialProgressCard(margin: EdgeInsets.only(top: 14)),
          const SizedBox(height: 18),

          // ── Stats grid (row 1) ─────────────────────────────────
          FadeInUp(
            delayMs: 60,
            child: IntrinsicHeight(
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Expanded(
                    child: StatTile(
                      label: 'Total Members',
                      value: '${stats['members'] ?? 0}',
                      icon: Icons.people_rounded,
                      color: AppTheme.brand,
                      onTap: () => ref.read(navIndexProvider.notifier).state = 1,
                    ),
                  ),
                  const SizedBox(width: 12),
                  Expanded(
                    child: isBronze
                        ? StatTile(
                            label: 'Expiring This Month',
                            value: '${stats['expiring_this_month'] ?? 0}',
                            icon: Icons.event_busy_rounded,
                            color: AppTheme.warning,
                            onTap: () => ref.read(navIndexProvider.notifier).state = 1,
                          )
                        : StatTile(
                            label: 'Trainers',
                            value: '${stats['trainers'] ?? 0}',
                            icon: Icons.sports_martial_arts_rounded,
                            color: AppTheme.success,
                            onTap: () => ref.read(navIndexProvider.notifier).state = 5,
                          ),
                  ),
                ],
              ),
            ),
          ),
          const SizedBox(height: 12),

          FadeInUp(
            delayMs: 90,
            child: IntrinsicHeight(
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Expanded(
                    child: StatTile(
                      label: 'Present Today',
                      value: '${stats['attendance_today'] ?? 0}',
                      icon: Icons.fact_check_rounded,
                      color: AppTheme.info,
                      onTap: () => ref.read(navIndexProvider.notifier).state = 2,
                    ),
                  ),
                  const SizedBox(width: 12),
                  Expanded(
                    child: StatTile(
                      label: 'Active Members',
                      value: '${stats['active_members'] ?? stats['active_memberships'] ?? 0}',
                      icon: Icons.verified_rounded,
                      color: AppTheme.warning,
                      onTap: () => ref.read(navIndexProvider.notifier).state = 1,
                    ),
                  ),
                ],
              ),
            ),
          ),
          const SizedBox(height: 12),

          if (showRevenueExpenseCard) ...[
            FadeInUp(delayMs: 120, child: _financeCard(stats)),
            const SizedBox(height: 24),
          ],

          const SectionHeader('Quick Actions'),
          const SizedBox(height: 14),
          FadeInUp(delayMs: 160, child: IntrinsicHeight(child: Row(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
            _quickAction(Icons.person_add_rounded, 'Add\nMember', AppTheme.brand, () async {
              final created = await Navigator.push(context, MaterialPageRoute(builder: (_) => const AddMemberScreen()));
              if (created == true) _load();
            }),
            _quickAction(Icons.qr_code_2_rounded, 'Gym QR', AppTheme.info, () => ref.read(navIndexProvider.notifier).state = 12),
            _quickAction(Icons.receipt_long_rounded, 'Invoice', AppTheme.success, () => ref.read(navIndexProvider.notifier).state = 13),
            _quickAction(Icons.account_balance_wallet_rounded, 'Add\nExpense', AppTheme.danger, () => ref.read(navIndexProvider.notifier).state = 8),
            _quickAction(Icons.campaign_rounded, 'Notices', const Color(0xFF8B5CF6), () => ref.read(navIndexProvider.notifier).state = 10),
          ]))),
          const SizedBox(height: 24),

          // 1. Expiring soon (≤ 5 days) → View all = expiring in 14 days
          _memberSection(
            title: 'Expiring Soon',
            subtitle: 'Next 5 days',
            list: (data!['expiring_members'] as List?) ?? [],
            kind: _RowKind.expiring,
            onViewAll: () { ref.read(membersProvider.notifier).load(status: 'expiring_14'); ref.read(navIndexProvider.notifier).state = 1; },
            emptyIcon: Icons.event_available_rounded,
            emptyColor: AppTheme.success,
            emptyTitle: 'No renewals due this week',
            emptySub: 'Nobody expires in the next 5 days. Nice.',
            delay: 180,
          ),
          const SizedBox(height: 18),

          // 2. Expired
          _memberSection(
            title: 'Expired Members',
            list: (data!['expired_members'] as List?) ?? [],
            kind: _RowKind.expired,
            onViewAll: () { ref.read(membersProvider.notifier).load(status: 'expired'); ref.read(navIndexProvider.notifier).state = 1; },
            emptyIcon: Icons.verified_rounded,
            emptyColor: AppTheme.info,
            emptyTitle: 'No expired members',
            emptySub: 'Every member has an active plan.',
            delay: 260,
          ),
          const SizedBox(height: 18),

          // 3. Recently joined
          _memberSection(
            title: 'Recent Members',
            list: (data!['recent_members'] as List?) ?? [],
            kind: _RowKind.recent,
            onViewAll: () { ref.read(membersProvider.notifier).load(status: 'all'); ref.read(navIndexProvider.notifier).state = 1; },
            emptyIcon: Icons.person_add_alt_1_rounded,
            emptyColor: AppTheme.brand,
            emptyTitle: 'No members yet',
            emptySub: 'Add your first member to see them here.',
            emptyAction: 'Add member',
            onEmptyAction: () async {
              final created = await Navigator.push(context, MaterialPageRoute(builder: (_) => const AddMemberScreen()));
              if (created == true) _load();
            },
            delay: 340,
          ),
          const SizedBox(height: 14),
          const SectionHeader("Today's Attendance"),
          const SizedBox(height: 12),
          ...(() {
            final list = (data!['today_checkins'] as List?) ?? [];
            if (list.isEmpty) {
              return [
                SurfaceCard(
                  child: Row(children: [
                    IconBadge(Icons.event_busy_rounded, color: context.tokens.textTertiary),
                    const SizedBox(width: 12),
                    Text('No attendance yet today', style: context.typo.bodyMedium),
                  ]),
                )
              ];
            }
            return list
                .take(5)
                .toList()
                .asMap()
                .entries
                .map((e) => FadeInUp(
                      delayMs: 200 + e.key * 30,
                      child: Padding(
                        padding: const EdgeInsets.only(bottom: 10),
                        child: _checkinRow(e.value),
                      ),
                    ))
                .toList();
          }()),
            ]),
          ),
        ),
      ],
          ),
        ),
        if (setupCta != null) setupCta,
      ],
    );
  }

  // Single hero: if trial offer active (Day 3-7) show offer hero, else regular greeting hero
  Widget _heroCard(String name, Map<String, dynamic>? trialOffer) {
    final isTrialActive = trialOffer != null && trialOffer['is_active'] == true;
    final secondsRemaining = trialOffer != null ? (trialOffer['seconds_remaining'] as int? ?? 0) : 0;

    // iOS: App Store rules don't allow promoting out-of-app purchase of the
    // GymXBook subscription, so the paid-offer hero is Android-only.
    final isIOS = defaultTargetPlatform == TargetPlatform.iOS;
    if (isTrialActive && secondsRemaining > 0 && !isIOS) {
      return _OfferHeroCard(name: name, trialOffer: trialOffer);
    }

    // Regular greeting hero - professional minimal with multi-color blobs
    return Container(
      padding: const EdgeInsets.all(20),
      decoration: BoxDecoration(
        gradient: AppTheme.darkHeroGradient,
        borderRadius: BorderRadius.circular(26),
        boxShadow: [BoxShadow(color: Colors.black.withOpacity(0.25), blurRadius: 24, offset: const Offset(0, 10), spreadRadius: -6)],
      ),
      child: Stack(children: [
        Positioned(right: -10, top: -20, child: Icon(Icons.local_fire_department_rounded, size: 120, color: AppTheme.brand.withOpacity(0.16))),
        Positioned(left: -20, bottom: -30, child: Container(width: 100, height: 100, decoration: BoxDecoration(shape: BoxShape.circle, gradient: RadialGradient(colors: [const Color(0xFF6366F1).withOpacity(0.18), Colors.transparent])))),
        Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Text('${_greeting()},', style: GoogleFonts.poppins(color: Colors.white.withOpacity(0.7), fontSize: 13.5, fontWeight: FontWeight.w500)),
          const SizedBox(height: 2),
          Text(name, style: GoogleFonts.spaceGrotesk(color: Colors.white, fontSize: 26, fontWeight: FontWeight.w700, letterSpacing: -0.5)),
          const SizedBox(height: 14),
          Container(padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8), decoration: BoxDecoration(color: Colors.white.withOpacity(0.10), borderRadius: BorderRadius.circular(14), border: Border.all(color: Colors.white.withOpacity(0.12))),
            child: Row(mainAxisSize: MainAxisSize.min, children: [
              Icon(Icons.bolt_rounded, color: AppTheme.brandAmber, size: 16),
              const SizedBox(width: 6),
              Text('Your gym is running smoothly', style: GoogleFonts.poppins(color: Colors.white, fontSize: 12.5, fontWeight: FontWeight.w600)),
            ]),
          ),
        ]),
      ]),
    );
  }

  Widget _financeCard(Map stats) {
    return SurfaceCard(
      padding: const EdgeInsets.all(18),
      child: Column(children: [
        Row(children: [
          Text('This Month', style: context.typo.titleSmall),
          const Spacer(),
          Icon(Icons.calendar_month_rounded, size: 16, color: context.tokens.textTertiary),
        ]),
        const SizedBox(height: 16),
        Row(children: [
          Expanded(child: _financeCell('Revenue', '${stats['revenue'] ?? 0}', Icons.trending_up_rounded, AppTheme.success)),
          Container(width: 1, height: 42, color: context.tokens.border),
          Expanded(child: _financeCell('Expense', '${stats['expenses'] ?? 0}', Icons.trending_down_rounded, AppTheme.danger)),
        ]),
      ]),
    );
  }

  Widget _financeCell(String label, String value, IconData icon, Color color) {
    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: 6),
      child: Row(children: [
        IconBadge(icon, color: color, size: 40, iconSize: 20),
        const SizedBox(width: 12),
        Expanded(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Text(label, style: context.typo.bodySmall?.copyWith(color: context.tokens.textTertiary)),
          const SizedBox(height: 2),
          CountUp(num.tryParse(value.replaceAll(',', '')) ?? 0, prefix: '₹', style: context.typo.titleLarge?.copyWith(fontFamily: GoogleFonts.spaceGrotesk().fontFamily, fontWeight: FontWeight.w700)),
        ])),
      ]),
    );
  }

  /// Quick actions are intentionally monochrome (neutral grey) — the colour
  /// argument is kept so call sites stay untouched, but it is not used.
  Widget _quickAction(IconData icon, String label, Color _, VoidCallback onTap) {
    final tk = context.tokens;
    return Expanded(
      child: Pressable(
        onTap: onTap,
        radius: 20,
        child: Column(children: [
          // Icon sits in a white card (same surface/shadow as the stat tiles);
          // the label stays outside, below it.
          Center(
            child: SurfaceCard(
              padding: EdgeInsets.zero,
              radius: 16,
              child: SizedBox(
                width: 62,
                height: 62,
                child: Icon(icon, color: tk.textSecondary, size: 28),
              ),
            ),
          ),
          const SizedBox(height: 7),
          SizedBox(
            height: 28,
            child: Text(label, textAlign: TextAlign.center, maxLines: 2, overflow: TextOverflow.ellipsis,
                style: context.typo.bodySmall?.copyWith(fontWeight: FontWeight.w600, fontSize: 10.5, height: 1.15)),
          ),
        ]),
      ),
    );
  }

  /// Section header + up to 3 member rows, or a friendly empty card.
  Widget _memberSection({
    required String title,
    String? subtitle,
    required List list,
    required _RowKind kind,
    required VoidCallback onViewAll,
    required IconData emptyIcon,
    required Color emptyColor,
    required String emptyTitle,
    required String emptySub,
    String? emptyAction,
    VoidCallback? onEmptyAction,
    int delay = 180,
  }) {
    final tk = context.tokens;
    final rows = list.take(3).toList();
    return Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
      Row(crossAxisAlignment: CrossAxisAlignment.end, children: [
        Expanded(child: SectionHeader(title, action: rows.isEmpty ? null : 'View all', onAction: rows.isEmpty ? null : onViewAll)),
      ]),
      if (subtitle != null && rows.isNotEmpty)
        Padding(
          padding: const EdgeInsets.only(top: 2),
          child: Text(subtitle, style: context.typo.bodySmall?.copyWith(color: tk.textTertiary)),
        ),
      const SizedBox(height: 12),
      if (rows.isEmpty)
        FadeInUp(
          delayMs: delay,
          child: SurfaceCard(
            padding: const EdgeInsets.all(14),
            child: Row(children: [
              Container(
                width: 44, height: 44,
                decoration: BoxDecoration(color: emptyColor.withOpacity(.10), borderRadius: BorderRadius.circular(14)),
                child: Icon(emptyIcon, color: emptyColor, size: 22),
              ),
              const SizedBox(width: 12),
              Expanded(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Text(emptyTitle, style: context.typo.titleSmall?.copyWith(fontWeight: FontWeight.w700)),
                const SizedBox(height: 2),
                Text(emptySub, style: context.typo.bodySmall?.copyWith(color: tk.textTertiary, height: 1.3)),
              ])),
              if (emptyAction != null && onEmptyAction != null) ...[
                const SizedBox(width: 8),
                TextButton(
                  onPressed: onEmptyAction,
                  style: TextButton.styleFrom(padding: const EdgeInsets.symmetric(horizontal: 10), minimumSize: const Size(0, 34), visualDensity: VisualDensity.compact),
                  child: Text(emptyAction, style: context.typo.labelMedium?.copyWith(color: AppTheme.brand, fontWeight: FontWeight.w800)),
                ),
              ],
            ]),
          ),
        )
      else
        ...rows.asMap().entries.map((e) => FadeInUp(
              delayMs: delay + e.key * 40,
              child: Padding(
                padding: const EdgeInsets.only(bottom: 10),
                child: _memberRow(Map<String, dynamic>.from(e.value as Map), kind: kind),
              ),
            )),
    ]);
  }

  Widget _memberRow(Map m, {_RowKind kind = _RowKind.recent}) {
    final memberId = int.tryParse((m['id'] ?? m['user_id'] ?? 0).toString()) ?? 0;
    final tk = context.tokens;
    final plan = (m['plan_name'] ?? 'No Plan').toString();

    String line;
    Color lineColor = tk.textTertiary;
    Widget? trailing;
    switch (kind) {
      case _RowKind.expiring:
        final days = _daysUntil(m['membership_expiry_date']);
        line = '$plan • ${DateFormatter.formatDate((m['membership_expiry_date'] ?? '').toString())}';
        final urgent = days != null && days <= 2;
        final badgeColor = urgent ? AppTheme.danger : AppTheme.warning;
        final badgeText = days == null ? 'Soon' : days <= 0 ? 'Today' : days == 1 ? 'Tomorrow' : '$days days';
        trailing = Container(
          padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 4),
          decoration: BoxDecoration(color: badgeColor.withOpacity(.12), borderRadius: BorderRadius.circular(8)),
          child: Text(badgeText, style: context.typo.labelSmall?.copyWith(color: badgeColor, fontWeight: FontWeight.w800)),
        );
        break;
      case _RowKind.expired:
        line = '$plan • ${_expiredAgo(m['membership_expiry_date'])}';
        lineColor = AppTheme.danger;
        break;
      case _RowKind.recent:
        line = '$plan${m['joined_at'] != null ? ' • Joined ${DateFormatter.formatDate(m['joined_at'].toString())}' : ''}';
        break;
    }

    return SurfaceCard(
      padding: const EdgeInsets.all(12),
      onTap: () async {
        if (memberId > 0) {
          final changed = await Navigator.push<bool>(context, MaterialPageRoute(builder: (_) => MemberDetailScreen(memberId: memberId, memberName: m['name'] ?? '')));
          if (changed == true && mounted) _load();
        }
      },
      child: Row(children: [
        GxAvatar(name: m['name'] ?? 'M', imageUrl: m['profile_photo_url']?.toString(), size: 44),
        const SizedBox(width: 12),
        Expanded(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Text(m['name'] ?? '', maxLines: 1, overflow: TextOverflow.ellipsis, style: context.typo.titleSmall),
          const SizedBox(height: 2),
          Text(line, maxLines: 1, overflow: TextOverflow.ellipsis, style: context.typo.bodySmall?.copyWith(color: lineColor)),
        ])),
        if (trailing != null) ...[const SizedBox(width: 8), trailing],
        const SizedBox(width: 4),
        Icon(Icons.chevron_right_rounded, size: 20, color: tk.textTertiary),
      ]),
    );
  }

  /// Days from today until [raw] (0 = today, negative = past); null if unparsable.
  int? _daysUntil(dynamic raw) {
    final date = DateTime.tryParse((raw ?? '').toString());
    if (date == null) return null;
    final now = DateTime.now();
    return DateTime(date.year, date.month, date.day).difference(DateTime(now.year, now.month, now.day)).inDays;
  }

  String _expiredAgo(dynamic raw) {
    final date = DateTime.tryParse((raw ?? '').toString());
    if (date == null) return 'Expired';
    final days = DateTime.now().difference(DateTime(date.year, date.month, date.day)).inDays;
    return days <= 0 ? 'Expired today' : 'Expired $days ${days == 1 ? 'day' : 'days'} ago';
  }

  Widget _checkinRow(Map c) {
    final inTime = (c['checked_in_time'] ?? '').toString();
    final outTime = (c['checked_out_time'] ?? '').toString();
    final isAuto = (c['notes'] ?? '').toString().contains('Auto checkout');
    return SurfaceCard(
      padding: const EdgeInsets.all(12),
      child: Row(children: [
        IconBadge(Icons.check_circle_rounded, color: AppTheme.success, size: 38, iconSize: 18),
        const SizedBox(width: 12),
        Expanded(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Text(c['name'] ?? '', style: context.typo.titleSmall),
          const SizedBox(height: 2),
          Row(children: [
            Text('In: ${inTime.length >= 5 ? inTime.substring(0, 5) : inTime}', style: context.typo.bodySmall?.copyWith(color: AppTheme.success, fontWeight: FontWeight.w600, fontSize: 11)),
            if (outTime.isNotEmpty) ...[
              const SizedBox(width: 8),
              Text('Out: ${outTime.length >= 5 ? outTime.substring(0, 5) : outTime}${isAuto ? ' (Auto)' : ''}', style: context.typo.bodySmall?.copyWith(color: AppTheme.warning, fontWeight: FontWeight.w600, fontSize: 11)),
            ],
          ]),
        ])),
      ]),
    );
  }
}

// ── Compact Professional Offer Hero - SAME SIZE as subscription banner ──
// Multi-color indigo/violet/amber, minimal, animated text + seconds countdown, no Day 3-7
class _OfferHeroCard extends ConsumerStatefulWidget {
  final String name;
  final Map<String, dynamic> trialOffer;
  const _OfferHeroCard({required this.name, required this.trialOffer});

  @override
  ConsumerState<_OfferHeroCard> createState() => _OfferHeroCardState();
}

class _OfferHeroCardState extends ConsumerState<_OfferHeroCard> with TickerProviderStateMixin {
  late int _secondsRemaining;
  Timer? _timer;
  late AnimationController _pulseController;
  late Animation<double> _pulseAnimation;
  late AnimationController _fadeController;
  late Animation<double> _fadeAnimation;
  late Animation<Offset> _slideAnimation;

  @override
  void initState() {
    super.initState();
    _secondsRemaining = widget.trialOffer['seconds_remaining'] as int? ?? 0;
    _timer = Timer.periodic(const Duration(seconds: 1), (_) {
      if (!mounted) return;
      if (_secondsRemaining <= 0) { _timer?.cancel(); return; }
      setState(() => _secondsRemaining--);
    });
    _pulseController = AnimationController(vsync: this, duration: const Duration(milliseconds: 1400))..repeat(reverse: true);
    _pulseAnimation = Tween<double>(begin: 0.92, end: 1.08).animate(CurvedAnimation(parent: _pulseController, curve: Curves.easeInOut));

    _fadeController = AnimationController(vsync: this, duration: const Duration(milliseconds: 700));
    _fadeAnimation = CurvedAnimation(parent: _fadeController, curve: Curves.easeOutCubic);
    _slideAnimation = Tween<Offset>(begin: const Offset(0, 0.18), end: Offset.zero).animate(CurvedAnimation(parent: _fadeController, curve: Curves.easeOutCubic));
    _fadeController.forward();
  }

  @override
  void dispose() {
    _timer?.cancel();
    _pulseController.dispose();
    _fadeController.dispose();
    super.dispose();
  }

  String _greeting() {
    final h = DateTime.now().hour;
    if (h < 12) return 'Good morning';
    if (h < 17) return 'Good afternoon';
    return 'Good evening';
  }

  // Always include seconds
  String _formatCountdown(int totalSeconds) {
    if (totalSeconds <= 0) return 'Expired';
    final d = totalSeconds ~/ 86400;
    final h = (totalSeconds % 86400) ~/ 3600;
    final m = (totalSeconds % 3600) ~/ 60;
    final s = totalSeconds % 60;
    if (d > 0) return '${d}d ${h}h ${m}m ${s}s';
    if (h > 0) return '${h}h ${m}m ${s}s';
    return '${m}m ${s}s';
  }

  @override
  Widget build(BuildContext context) {
    final discounts = widget.trialOffer['discounts'] as Map<String, dynamic>?;
    final bronzeOff = discounts?['bronze'] ?? 50;
    final silverOff = discounts?['silver'] ?? 100;

    return Container(
      decoration: BoxDecoration(
        gradient: const LinearGradient(
          begin: Alignment.topLeft,
          end: Alignment.bottomRight,
          colors: [Color(0xFF0F172A), Color(0xFF312E81), Color(0xFF4338CA), Color(0xFF6366F1)],
        ),
        borderRadius: BorderRadius.circular(20),
        boxShadow: [BoxShadow(color: const Color(0xFF4338CA).withOpacity(.30), blurRadius: 20, offset: const Offset(0, 10), spreadRadius: -6)],
      ),
      clipBehavior: Clip.antiAlias,
      child: Stack(
        children: [
          Positioned(right: -20, top: -30, child: Container(width: 120, height: 120, decoration: BoxDecoration(shape: BoxShape.circle, color: const Color(0xFFFFB020).withOpacity(0.18)))),
          Positioned(left: -20, bottom: -20, child: Container(width: 100, height: 100, decoration: BoxDecoration(shape: BoxShape.circle, color: const Color(0xFF8B5CF6).withOpacity(0.20)))),
          Positioned.fill(child: Opacity(opacity: 0.04, child: CustomPaint(painter: _DotPatternPainter()))),
          // Content - compact same as subscription banner (padding 16)
          Padding(
            padding: const EdgeInsets.all(16),
            child: FadeTransition(
              opacity: _fadeAnimation,
              child: SlideTransition(
                position: _slideAnimation,
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    // Top row - same as subscription banner
                    Row(
                      children: [
                        Container(
                          padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
                          decoration: BoxDecoration(color: const Color(0xFFFFB020).withOpacity(0.18), borderRadius: BorderRadius.circular(10), border: Border.all(color: const Color(0xFFFFB020).withOpacity(0.35))),
                          child: Row(mainAxisSize: MainAxisSize.min, children: [
                            ScaleTransition(scale: _pulseAnimation, child: const Icon(Icons.auto_awesome_rounded, size: 12, color: Color(0xFFFFB020))),
                            const SizedBox(width: 5),
                            Text('LIMITED OFFER', style: GoogleFonts.poppins(fontSize: 10, fontWeight: FontWeight.w800, color: const Color(0xFFFFB020), letterSpacing: 0.8)),
                          ]),
                        ),
                        const Spacer(),
                        // Countdown with seconds - no animation
                        Container(
                          padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 6),
                          decoration: BoxDecoration(color: Colors.white, borderRadius: BorderRadius.circular(20), boxShadow: [BoxShadow(color: Colors.black.withOpacity(0.10), blurRadius: 8, offset: const Offset(0, 3))]),
                          child: Row(mainAxisSize: MainAxisSize.min, children: [
                            Container(width: 18, height: 18, decoration: BoxDecoration(color: const Color(0xFF0F172A), borderRadius: BorderRadius.circular(6)), child: const Icon(Icons.timer_rounded, size: 11, color: Colors.white)),
                            const SizedBox(width: 6),
                            Text(_formatCountdown(_secondsRemaining), style: GoogleFonts.spaceGrotesk(color: const Color(0xFF0F172A), fontSize: 12, fontWeight: FontWeight.w800)),
                          ]),
                        ),
                      ],
                    ),
                    const SizedBox(height: 10),
                    // Greeting with fade transition
                    AnimatedSwitcher(
                      duration: const Duration(milliseconds: 500),
                      child: Text('${_greeting()}, ${widget.name}', key: ValueKey(widget.name), style: GoogleFonts.poppins(color: Colors.white.withOpacity(0.68), fontSize: 11.5, fontWeight: FontWeight.w500, letterSpacing: 0.2)),
                    ),
                    const SizedBox(height: 3),
                    // Main offer - animated
                    Row(
                      crossAxisAlignment: CrossAxisAlignment.end,
                      children: [
                        Expanded(
                          child: AnimatedSwitcher(
                            duration: const Duration(milliseconds: 450),
                            transitionBuilder: (child, anim) => FadeTransition(opacity: anim, child: SlideTransition(position: Tween<Offset>(begin: const Offset(0, 0.25), end: Offset.zero).animate(anim), child: child)),
                            child: RichText(
                              key: ValueKey('$bronzeOff-$silverOff-${widget.trialOffer['percent']}'),
                              maxLines: 2,
                              overflow: TextOverflow.ellipsis,
                              text: widget.trialOffer['percent'] != null
                                  ? TextSpan(children: [
                                      TextSpan(text: 'Save ', style: GoogleFonts.spaceGrotesk(color: Colors.white, fontSize: 16, fontWeight: FontWeight.w600)),
                                      TextSpan(text: '${widget.trialOffer['percent']}%', style: GoogleFonts.spaceGrotesk(color: const Color(0xFFFFB020), fontSize: 18, fontWeight: FontWeight.w900)),
                                      TextSpan(text: ' on your first year', style: GoogleFonts.spaceGrotesk(color: Colors.white, fontSize: 16, fontWeight: FontWeight.w600)),
                                    ])
                                  : TextSpan(children: [
                                      TextSpan(text: 'Save up to ', style: GoogleFonts.spaceGrotesk(color: Colors.white, fontSize: 16, fontWeight: FontWeight.w600)),
                                      TextSpan(text: '₹$silverOff', style: GoogleFonts.spaceGrotesk(color: const Color(0xFFFFB020), fontSize: 18, fontWeight: FontWeight.w900)),
                                      TextSpan(text: ' on your plan', style: GoogleFonts.spaceGrotesk(color: Colors.white, fontSize: 16, fontWeight: FontWeight.w600)),
                                    ]),
                            ),
                          ),
                        ),
                        const SizedBox(width: 8),
                        // Compact CTA - redirect to Subscription (not Plans)
                        Pressable(
                          radius: 12,
                          onTap: () => Navigator.push(context, MaterialPageRoute(builder: (_) => const SubscriptionScreen())),
                          child: Container(
                            padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 7),
                            decoration: BoxDecoration(color: Colors.white, borderRadius: BorderRadius.circular(12), boxShadow: [BoxShadow(color: Colors.white.withOpacity(0.18), blurRadius: 10, offset: const Offset(0, 4))]),
                            child: Row(mainAxisSize: MainAxisSize.min, children: [
                              Text('Claim', style: GoogleFonts.poppins(color: const Color(0xFF1E1B4B), fontSize: 12, fontWeight: FontWeight.w800)),
                              const SizedBox(width: 4),
                              const Icon(Icons.arrow_forward_rounded, size: 13, color: Color(0xFF1E1B4B)),
                            ]),
                          ),
                        ),
                      ],
                    ),
                    const SizedBox(height: 8),
                    Row(children: [
                      Icon(Icons.verified_rounded, size: 11, color: Colors.white.withOpacity(0.5)),
                      const SizedBox(width: 5),
                      Text('One-time only • Limited time offer', style: GoogleFonts.poppins(color: Colors.white.withOpacity(0.55), fontSize: 10.5, fontWeight: FontWeight.w500)),
                    ]),
                  ],
                ),
              ),
            ),
          ),
        ],
      ),
    );
  }
}

class _DotPatternPainter extends CustomPainter {
  @override
  void paint(Canvas canvas, Size size) {
    final paint = Paint()..color = Colors.white;
    const gap = 18.0;
    const radius = 1.2;
    for (double x = 0; x < size.width; x += gap) {
      for (double y = 0; y < size.height; y += gap) {
        canvas.drawCircle(Offset(x, y), radius, paint);
      }
    }
  }
  @override
  bool shouldRepaint(covariant CustomPainter oldDelegate) => false;
}

/// Skeleton
class _DashboardSkeleton extends StatelessWidget {
  const _DashboardSkeleton();
  @override
  Widget build(BuildContext context) {
    return ListView(
      physics: const NeverScrollableScrollPhysics(),
      padding: EdgeInsets.fromLTRB(16, 4, 16, context.navSpace + 16),
      children: [
        const ShimmerBox(height: 142, radius: 26),
        const SizedBox(height: 18),
        Row(children: const [Expanded(child: ShimmerBox(height: 104, radius: 18)), SizedBox(width: 12), Expanded(child: ShimmerBox(height: 104, radius: 18))]),
        const SizedBox(height: 12),
        Row(children: const [Expanded(child: ShimmerBox(height: 104, radius: 18)), SizedBox(width: 12), Expanded(child: ShimmerBox(height: 104, radius: 18))]),
        const SizedBox(height: 12),
        const ShimmerBox(height: 104, radius: 22),
        const SizedBox(height: 25),
        const ShimmerBox(width: 120, height: 18, radius: 6),
        const SizedBox(height: 15),
        Row(children: const [Expanded(child: ShimmerBox(height: 88, radius: 18)), SizedBox(width: 12), Expanded(child: ShimmerBox(height: 88, radius: 18)), SizedBox(width: 12), Expanded(child: ShimmerBox(height: 88, radius: 18)), SizedBox(width: 12), Expanded(child: ShimmerBox(height: 88, radius: 18))]),
        const SizedBox(height: 25),
        const ShimmerBox(width: 160, height: 18, radius: 6),
        const SizedBox(height: 13),
        const ShimmerBox(height: 68, radius: 18),
        const SizedBox(height: 10),
        const ShimmerBox(height: 68, radius: 18),
      ],
    );
  }
}
