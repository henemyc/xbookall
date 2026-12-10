import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';
import 'package:gymxbook/core/widgets/ui.dart';
import 'package:gymxbook/core/utils/date_formatter.dart';
import 'package:url_launcher/url_launcher.dart';

// ─────────────────────────────────────────────────────────────────────
// Shared data + actions for the alternative Reports layouts
// (Compact / Tiles / Focus). The classic layout lives in reports_screen.
// ─────────────────────────────────────────────────────────────────────

class ReportData {
  final Map<String, dynamic> raw;
  const ReportData(this.raw);

  List _list(String k) => (raw[k] as List?) ?? const [];
  double _num(String k) => double.tryParse('${raw[k] ?? 0}') ?? 0;

  List get expiring7 => _list('expiring_7days');
  List get expiring14 => _list('expiring_8_14days');
  List get expired => _list('expired');
  List get newMembers => _list('new_members');
  List get plans => _list('plan_distribution');
  List get attendance => _list('attendance_chart');
  List get joinLeft => _list('join_left_chart');

  double get income => _num('monthly_income');
  double get expense => _num('monthly_expense');
  double get due => _num('due_amount');
  int get active => _num('active_count').toInt();
  int get expiredCount => raw['expired_count'] != null ? _num('expired_count').toInt() : expired.length;
  int get frozen => _num('frozen_count').toInt();
  int get left => _num('left_count').toInt();

  double sumPlan(List l) => l.fold<double>(0, (s, m) => s + (double.tryParse('${(m as Map)['plan_amount'] ?? 0}') ?? 0));
}

class ReportActions {
  final void Function(dynamic member) openMember;
  final void Function(String status) goToMembers;
  final VoidCallback openDue;
  final void Function(Map<String, dynamic> plan) openPlan;
  const ReportActions({required this.openMember, required this.goToMembers, required this.openDue, required this.openPlan});
}

String money(num v) {
  final s = v.toStringAsFixed(0);
  // 12345 → 12,345 (Indian grouping)
  if (s.length <= 3) return '₹$s';
  final last3 = s.substring(s.length - 3);
  var rest = s.substring(0, s.length - 3);
  final buf = <String>[];
  while (rest.length > 2) { buf.insert(0, rest.substring(rest.length - 2)); rest = rest.substring(0, rest.length - 2); }
  if (rest.isNotEmpty) buf.insert(0, rest);
  return '₹${buf.join(',')},$last3';
}

int? daysUntil(dynamic dateStr) {
  final d = DateTime.tryParse('$dateStr');
  if (d == null) return null;
  final now = DateTime.now();
  return DateTime(d.year, d.month, d.day).difference(DateTime(now.year, now.month, now.day)).inDays;
}

String dueLabel(dynamic dateStr) {
  final n = daysUntil(dateStr);
  if (n == null) return '';
  if (n == 0) return 'Today';
  if (n == 1) return 'Tomorrow';
  if (n > 0) return 'in $n d';
  if (n == -1) return 'Yesterday';
  return '${-n} d ago';
}

Future<void> _whatsapp(BuildContext context, Map m) async {
  var phone = (m['phone_number'] ?? '').toString().replaceAll(RegExp(r'[^0-9]'), '');
  if (phone.isEmpty) { Toast.error(context, 'No phone number'); return; }
  if (phone.length == 10) phone = '91$phone';
  final n = daysUntil(m['membership_expiry_date']) ?? 0;
  final text = n >= 0
      ? 'Hi ${m['name']}, your ${m['plan_name'] ?? 'gym'} membership expires on ${DateFormatter.formatDate(m['membership_expiry_date'])}. Please renew to continue without a break. 💪'
      : 'Hi ${m['name']}, your ${m['plan_name'] ?? 'gym'} membership expired on ${DateFormatter.formatDate(m['membership_expiry_date'])}. We miss you — renew today and get back on track! 💪';
  final uri = Uri.parse('https://wa.me/$phone?text=${Uri.encodeComponent(text)}');
  try { await launchUrl(uri, mode: LaunchMode.externalApplication); } catch (_) { if (context.mounted) Toast.error(context, 'Could not open WhatsApp'); }
}

/// Dense member row used by all three layouts.
Widget memberRow(BuildContext context, Map m, Color color, {required VoidCallback onTap, bool showWhatsapp = true, String? trailingOverride}) {
  final t = context.tokens;
  final expiry = m['membership_expiry_date'];
  final trailing = trailingOverride ?? dueLabel(expiry);
  return InkWell(
    onTap: onTap,
    borderRadius: BorderRadius.circular(12),
    child: Padding(
      padding: const EdgeInsets.symmetric(horizontal: 4, vertical: 7),
      child: Row(children: [
        GxAvatar(name: (m['name'] ?? 'M').toString(), size: 34, imageUrl: m['profile_photo_url']?.toString()),
        const SizedBox(width: 10),
        Expanded(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Text((m['name'] ?? '').toString(), maxLines: 1, overflow: TextOverflow.ellipsis, style: context.typo.titleSmall?.copyWith(fontSize: 13.5)),
          Text('${(m['plan_name'] ?? 'No plan').toString()} • ${DateFormatter.formatDate(expiry)}', maxLines: 1, overflow: TextOverflow.ellipsis, style: context.typo.bodySmall?.copyWith(color: t.textTertiary, fontSize: 11)),
        ])),
        if (trailing.isNotEmpty) ...[
          Container(
            padding: const EdgeInsets.symmetric(horizontal: 7, vertical: 3),
            decoration: BoxDecoration(color: color.withOpacity(0.12), borderRadius: BorderRadius.circular(8)),
            child: Text(trailing, style: GoogleFonts.poppins(fontSize: 10.5, fontWeight: FontWeight.w700, color: color)),
          ),
        ],
        if (showWhatsapp && (m['phone_number'] ?? '').toString().isNotEmpty) ...[
          const SizedBox(width: 4),
          IconButton(
            visualDensity: VisualDensity.compact, padding: EdgeInsets.zero, constraints: const BoxConstraints(minWidth: 32, minHeight: 32),
            onPressed: () => _whatsapp(context, m),
            icon: const Icon(Icons.chat_rounded, size: 18, color: Color(0xFF25D366)),
          ),
        ],
      ]),
    ),
  );
}

/// Full list of a bucket in a bottom sheet.
void showMemberListSheet(BuildContext context, {required String title, required List list, required Color color, required IconData icon, required void Function(dynamic) onOpen, String empty = 'Nothing here'}) {
  showAppSheet(context, maxHeightFactor: 0.85, child: Column(mainAxisSize: MainAxisSize.min, children: [
    Padding(
      padding: const EdgeInsets.fromLTRB(20, 6, 20, 10),
      child: Row(children: [
        IconBadge(icon, color: color),
        const SizedBox(width: 12),
        Expanded(child: Text(title, style: context.typo.titleLarge)),
        StatusBadge('${list.length}', color: color),
      ]),
    ),
    const Divider(height: 1),
    Flexible(
      child: list.isEmpty
          ? Padding(padding: const EdgeInsets.all(28), child: Text(empty, style: context.typo.bodyMedium?.copyWith(color: context.tokens.textTertiary)))
          : ListView.separated(
              shrinkWrap: true,
              padding: const EdgeInsets.fromLTRB(14, 8, 14, 24),
              itemCount: list.length,
              separatorBuilder: (_, __) => Divider(height: 1, color: context.tokens.border),
              itemBuilder: (ctx, i) => memberRow(ctx, list[i] as Map, color, onTap: () { Navigator.pop(ctx); onOpen(list[i]); }),
            ),
    ),
  ]));
}

Widget _sectionTitle(BuildContext context, String text, {Widget? trailing}) => Padding(
  padding: const EdgeInsets.only(bottom: 8, top: 2),
  child: Row(children: [
    Expanded(child: Text(text, style: context.typo.titleSmall?.copyWith(fontWeight: FontWeight.w800, letterSpacing: 0.2))),
    if (trailing != null) trailing,
  ]),
);

Widget _viewAll(BuildContext context, int count, VoidCallback onTap) => TextButton(
  onPressed: onTap,
  style: TextButton.styleFrom(visualDensity: VisualDensity.compact, padding: const EdgeInsets.symmetric(horizontal: 8)),
  child: Text('View all $count', style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w700)),
);

Widget _empty(BuildContext context, String text) => Padding(
  padding: const EdgeInsets.symmetric(vertical: 14),
  child: Center(child: Text(text, style: context.typo.bodySmall?.copyWith(color: context.tokens.textTertiary))),
);

/// Collapsible "Analytics" block that hosts the classic charts + calendar so
/// nothing is lost in the compact layouts.
Widget analyticsBlock(BuildContext context, List<Widget> children) {
  if (children.isEmpty) return const SizedBox.shrink();
  return SurfaceCard(
    padding: EdgeInsets.zero,
    child: Theme(
      data: Theme.of(context).copyWith(dividerColor: Colors.transparent),
      child: ExpansionTile(
        tilePadding: const EdgeInsets.symmetric(horizontal: 14),
        childrenPadding: const EdgeInsets.fromLTRB(12, 0, 12, 12),
        leading: IconBadge(Icons.insights_rounded, color: AppTheme.info, size: 34, iconSize: 17),
        title: Text('Attendance & charts', style: context.typo.titleSmall),
        subtitle: Text('Calendar · last 7 days · joined vs left', style: context.typo.bodySmall?.copyWith(color: context.tokens.textTertiary, fontSize: 11)),
        children: [for (final c in children) ...[c, const SizedBox(height: 12)]],
      ),
    ),
  );
}

// ═════════════════════════════════════════════════════════════════════
// 1. COMPACT — KPI strip + tabbed renewals list
// ═════════════════════════════════════════════════════════════════════
class CompactReport extends StatefulWidget {
  final ReportData d;
  final ReportActions a;
  final List<Widget> analytics;
  const CompactReport({super.key, required this.d, required this.a, required this.analytics});
  @override
  State<CompactReport> createState() => _CompactReportState();
}

class _CompactReportState extends State<CompactReport> {
  int tab = 0; // 0 = 1–7d, 1 = 8–14d, 2 = expired

  @override
  Widget build(BuildContext context) {
    final d = widget.d; final a = widget.a; final t = context.tokens;
    final buckets = [
      (label: '1–7 days', list: d.expiring7, color: AppTheme.warning, icon: Icons.hourglass_bottom_rounded, empty: 'No plans expiring in the next 7 days'),
      (label: '8–14 days', list: d.expiring14, color: AppTheme.info, icon: Icons.schedule_rounded, empty: 'No plans expiring in 8–14 days'),
      (label: 'Expired', list: d.expired, color: AppTheme.danger, icon: Icons.block_rounded, empty: 'No expired members 🎉'),
    ];
    final cur = buckets[tab];
    final preview = cur.list.take(6).toList();

    Widget kpi(String label, String value, IconData icon, Color color, {VoidCallback? onTap, String? sub}) => Expanded(
      child: SurfaceCard(
        onTap: onTap, radius: 16, padding: const EdgeInsets.fromLTRB(12, 11, 10, 11),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, mainAxisSize: MainAxisSize.min, children: [
          Row(children: [Icon(icon, size: 15, color: color), const SizedBox(width: 5), Expanded(child: Text(label, maxLines: 1, overflow: TextOverflow.ellipsis, style: context.typo.bodySmall?.copyWith(fontSize: 10.5, color: t.textTertiary, fontWeight: FontWeight.w600)))]),
          const SizedBox(height: 6),
          FittedBox(fit: BoxFit.scaleDown, alignment: Alignment.centerLeft, child: Text(value, style: GoogleFonts.spaceGrotesk(fontSize: 19, fontWeight: FontWeight.w800, height: 1, color: t.text))),
          if (sub != null) ...[const SizedBox(height: 3), Text(sub, maxLines: 1, overflow: TextOverflow.ellipsis, style: context.typo.bodySmall?.copyWith(fontSize: 10, color: color, fontWeight: FontWeight.w700))],
        ]),
      ),
    );

    Widget mini(String label, String value, Color color, {VoidCallback? onTap}) => Expanded(
      child: InkWell(onTap: onTap, borderRadius: BorderRadius.circular(12), child: Padding(
        padding: const EdgeInsets.symmetric(vertical: 8),
        child: Column(children: [
          Text(value, style: GoogleFonts.spaceGrotesk(fontSize: 16, fontWeight: FontWeight.w800, color: color)),
          const SizedBox(height: 2),
          Text(label, style: context.typo.bodySmall?.copyWith(fontSize: 10.5, color: t.textTertiary, fontWeight: FontWeight.w600)),
        ]),
      )),
    );

    return Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
      _sectionTitle(context, 'This month'),
      Row(children: [
        kpi('Collection', money(d.income), Icons.account_balance_wallet_rounded, AppTheme.success),
        const SizedBox(width: 8),
        kpi('Due', money(d.due), Icons.error_outline_rounded, AppTheme.warning, onTap: a.openDue, sub: d.due > 0 ? 'tap to collect' : 'all clear'),
        const SizedBox(width: 8),
        kpi('New members', '${d.newMembers.length}', Icons.person_add_alt_1_rounded, AppTheme.brand,
            onTap: () => showMemberListSheet(context, title: 'New this month', list: d.newMembers, color: AppTheme.brand, icon: Icons.person_add_rounded, onOpen: a.openMember, empty: 'No new members this month')),
      ]),
      const SizedBox(height: 14),

      _sectionTitle(context, 'Renewals', trailing: Text(money(d.sumPlan(cur.list)), style: context.typo.bodySmall?.copyWith(fontWeight: FontWeight.w800, color: cur.color))),
      SurfaceCard(
        padding: const EdgeInsets.fromLTRB(10, 10, 10, 6), radius: 18,
        child: Column(children: [
          // segmented tabs with counts
          Container(
            padding: const EdgeInsets.all(3),
            decoration: BoxDecoration(color: t.surfaceAlt, borderRadius: BorderRadius.circular(12)),
            child: Row(children: [
              for (var i = 0; i < buckets.length; i++)
                Expanded(child: GestureDetector(
                  onTap: () => setState(() => tab = i),
                  child: AnimatedContainer(
                    duration: const Duration(milliseconds: 160),
                    padding: const EdgeInsets.symmetric(vertical: 7),
                    decoration: BoxDecoration(color: tab == i ? t.surface : Colors.transparent, borderRadius: BorderRadius.circular(10), boxShadow: tab == i ? [BoxShadow(color: Colors.black.withOpacity(0.06), blurRadius: 6, offset: const Offset(0, 2))] : null),
                    child: Row(mainAxisAlignment: MainAxisAlignment.center, children: [
                      Text(buckets[i].label, style: context.typo.labelMedium?.copyWith(fontSize: 11.5, fontWeight: FontWeight.w700, color: tab == i ? t.text : t.textSecondary)),
                      const SizedBox(width: 5),
                      Container(
                        padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 1),
                        decoration: BoxDecoration(color: buckets[i].color.withOpacity(tab == i ? 0.18 : 0.10), borderRadius: BorderRadius.circular(8)),
                        child: Text('${buckets[i].list.length}', style: GoogleFonts.poppins(fontSize: 10, fontWeight: FontWeight.w800, color: buckets[i].color)),
                      ),
                    ]),
                  ),
                )),
            ]),
          ),
          const SizedBox(height: 4),
          if (preview.isEmpty) _empty(context, cur.empty)
          else ...[
            for (var i = 0; i < preview.length; i++) ...[
              if (i > 0) Divider(height: 1, color: t.border),
              memberRow(context, preview[i] as Map, cur.color, onTap: () => a.openMember(preview[i])),
            ],
          ],
          if (cur.list.length > preview.length)
            Align(alignment: Alignment.centerRight, child: _viewAll(context, cur.list.length, () => showMemberListSheet(context, title: 'Expiring ${cur.label}'.replaceAll('Expiring Expired', 'Expired members'), list: cur.list, color: cur.color, icon: cur.icon, onOpen: a.openMember))),
        ]),
      ),
      const SizedBox(height: 14),

      _sectionTitle(context, 'Members & money'),
      SurfaceCard(
        padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 2), radius: 16,
        child: Row(children: [
          mini('Active', '${d.active}', AppTheme.success, onTap: () => a.goToMembers('active')),
          mini('Expired', '${d.expiredCount}', AppTheme.danger, onTap: () => a.goToMembers('expired')),
          mini('Frozen', '${d.frozen}', AppTheme.info, onTap: () => a.goToMembers('frozen')),
          mini('Left', '${d.left}', t.textTertiary, onTap: () => a.goToMembers('left')),
          mini('Expense', money(d.expense), AppTheme.danger),
        ]),
      ),
      const SizedBox(height: 14),

      if (d.plans.isNotEmpty) ...[
        _sectionTitle(context, 'Plans'),
        Wrap(spacing: 8, runSpacing: 8, children: [
          for (final p in d.plans.whereType<Map>())
            Pressable(radius: 12, onTap: () => a.openPlan(Map<String, dynamic>.from(p)), child: Container(
              padding: const EdgeInsets.symmetric(horizontal: 11, vertical: 7),
              decoration: BoxDecoration(color: t.surface, borderRadius: BorderRadius.circular(12), border: Border.all(color: t.border)),
              child: Row(mainAxisSize: MainAxisSize.min, children: [
                Text((p['title'] ?? '').toString(), style: context.typo.labelMedium?.copyWith(fontWeight: FontWeight.w700)),
                const SizedBox(width: 6),
                Text('${p['member_count'] ?? 0}', style: GoogleFonts.spaceGrotesk(fontSize: 13, fontWeight: FontWeight.w800, color: AppTheme.brand)),
              ]),
            )),
        ]),
        const SizedBox(height: 14),
      ],

      analyticsBlock(context, widget.analytics),
    ]);
  }
}

// ═════════════════════════════════════════════════════════════════════
// 2. TILES — big-number grid
// ═════════════════════════════════════════════════════════════════════
class TilesReport extends StatelessWidget {
  final ReportData d;
  final ReportActions a;
  final List<Widget> analytics;
  const TilesReport({super.key, required this.d, required this.a, required this.analytics});

  @override
  Widget build(BuildContext context) {
    final t = context.tokens;

    Widget tile(String label, String value, IconData icon, Color color, {VoidCallback? onTap, String? sub}) => Pressable(
      radius: 18, onTap: onTap ?? () {},
      child: Container(
        padding: const EdgeInsets.fromLTRB(12, 12, 12, 11),
        decoration: BoxDecoration(
          color: color.withOpacity(0.10),
          borderRadius: BorderRadius.circular(18),
          border: Border.all(color: color.withOpacity(0.25)),
        ),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, mainAxisAlignment: MainAxisAlignment.spaceBetween, children: [
          Container(width: 30, height: 30, decoration: BoxDecoration(color: color.withOpacity(0.18), borderRadius: BorderRadius.circular(10)), child: Icon(icon, size: 16, color: color)),
          const Spacer(),
          FittedBox(fit: BoxFit.scaleDown, alignment: Alignment.centerLeft, child: Text(value, style: GoogleFonts.spaceGrotesk(fontSize: 22, fontWeight: FontWeight.w800, height: 1, color: t.text))),
          const SizedBox(height: 4),
          Text(label, maxLines: 1, overflow: TextOverflow.ellipsis, style: context.typo.bodySmall?.copyWith(fontSize: 11, color: t.textSecondary, fontWeight: FontWeight.w600)),
          if (sub != null) Text(sub, maxLines: 1, overflow: TextOverflow.ellipsis, style: context.typo.bodySmall?.copyWith(fontSize: 10, color: color, fontWeight: FontWeight.w700)),
        ]),
      ),
    );

    void sheet(String title, List list, Color color, IconData icon, String empty) =>
        showMemberListSheet(context, title: title, list: list, color: color, icon: icon, onOpen: a.openMember, empty: empty);

    final tiles = <Widget>[
      tile('Collection', money(d.income), Icons.account_balance_wallet_rounded, AppTheme.success, sub: 'this month'),
      tile('Due', money(d.due), Icons.error_outline_rounded, AppTheme.warning, onTap: a.openDue, sub: 'pending'),
      tile('New members', '${d.newMembers.length}', Icons.person_add_alt_1_rounded, AppTheme.brand, sub: 'this month',
          onTap: () => sheet('New this month', d.newMembers, AppTheme.brand, Icons.person_add_rounded, 'No new members this month')),
      tile('Expiring', '${d.expiring7.length}', Icons.hourglass_bottom_rounded, AppTheme.warning, sub: '1–7 days · ${money(d.sumPlan(d.expiring7))}',
          onTap: () => sheet('Expiring in 1–7 days', d.expiring7, AppTheme.warning, Icons.hourglass_bottom_rounded, 'No plans expiring in the next 7 days')),
      tile('Expiring', '${d.expiring14.length}', Icons.schedule_rounded, AppTheme.info, sub: '8–14 days · ${money(d.sumPlan(d.expiring14))}',
          onTap: () => sheet('Expiring in 8–14 days', d.expiring14, AppTheme.info, Icons.schedule_rounded, 'No plans expiring in 8–14 days')),
      tile('Expired', '${d.expiredCount}', Icons.block_rounded, AppTheme.danger, sub: 'need renewal',
          onTap: () => sheet('Expired members', d.expired, AppTheme.danger, Icons.block_rounded, 'No expired members 🎉')),
    ];

    final small = <Widget>[
      tile('Active', '${d.active}', Icons.check_circle_rounded, AppTheme.success, onTap: () => a.goToMembers('active')),
      tile('Frozen', '${d.frozen}', Icons.ac_unit_rounded, AppTheme.info, onTap: () => a.goToMembers('frozen')),
      tile('Left', '${d.left}', Icons.logout_rounded, const Color(0xFF6B7280), onTap: () => a.goToMembers('left')),
      tile('Expense', money(d.expense), Icons.trending_down_rounded, AppTheme.danger, sub: 'this month'),
    ];

    return Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
      GridView.count(
        crossAxisCount: 3, shrinkWrap: true, physics: const NeverScrollableScrollPhysics(),
        mainAxisSpacing: 10, crossAxisSpacing: 10, childAspectRatio: 0.98,
        children: tiles,
      ),
      const SizedBox(height: 10),
      GridView.count(
        crossAxisCount: 4, shrinkWrap: true, physics: const NeverScrollableScrollPhysics(),
        mainAxisSpacing: 10, crossAxisSpacing: 10, childAspectRatio: 0.82,
        children: small,
      ),
      const SizedBox(height: 16),

      // Next up — the 5 soonest renewals across both windows.
      Builder(builder: (_) {
        final soon = [...d.expiring7, ...d.expiring14].take(5).toList();
        return Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          _sectionTitle(context, 'Next renewals'),
          SurfaceCard(
            padding: const EdgeInsets.fromLTRB(10, 4, 10, 4), radius: 18,
            child: soon.isEmpty
                ? _empty(context, 'Nothing due in the next 14 days')
                : Column(children: [
                    for (var i = 0; i < soon.length; i++) ...[
                      if (i > 0) Divider(height: 1, color: t.border),
                      memberRow(context, soon[i] as Map, (daysUntil((soon[i] as Map)['membership_expiry_date']) ?? 0) <= 7 ? AppTheme.warning : AppTheme.info, onTap: () => a.openMember(soon[i])),
                    ],
                  ]),
          ),
          const SizedBox(height: 16),
        ]);
      }),

      if (d.plans.isNotEmpty) ...[
        _sectionTitle(context, 'Plans'),
        SizedBox(
          height: 78,
          child: ListView.separated(
            scrollDirection: Axis.horizontal,
            itemCount: d.plans.length,
            separatorBuilder: (_, __) => const SizedBox(width: 8),
            itemBuilder: (_, i) {
              final p = Map<String, dynamic>.from(d.plans[i] as Map);
              return Pressable(radius: 14, onTap: () => a.openPlan(p), child: Container(
                width: 132,
                padding: const EdgeInsets.all(11),
                decoration: BoxDecoration(color: t.surface, borderRadius: BorderRadius.circular(14), border: Border.all(color: t.border)),
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, mainAxisAlignment: MainAxisAlignment.spaceBetween, children: [
                  Text((p['title'] ?? '').toString(), maxLines: 1, overflow: TextOverflow.ellipsis, style: context.typo.labelMedium?.copyWith(fontWeight: FontWeight.w700)),
                  Row(crossAxisAlignment: CrossAxisAlignment.end, children: [
                    Text('${p['member_count'] ?? 0}', style: GoogleFonts.spaceGrotesk(fontSize: 20, fontWeight: FontWeight.w800, height: 1, color: AppTheme.brand)),
                    const SizedBox(width: 4),
                    Expanded(child: Text('₹${p['amount']}', maxLines: 1, overflow: TextOverflow.ellipsis, style: context.typo.bodySmall?.copyWith(fontSize: 10.5, color: t.textTertiary))),
                  ]),
                ]),
              ));
            },
          ),
        ),
        const SizedBox(height: 16),
      ],

      analyticsBlock(context, analytics),
    ]);
  }
}

// ═════════════════════════════════════════════════════════════════════
// 3. FOCUS — money hero + 14-day renewal timeline
// ═════════════════════════════════════════════════════════════════════
class FocusReport extends StatelessWidget {
  final ReportData d;
  final ReportActions a;
  final List<Widget> analytics;
  const FocusReport({super.key, required this.d, required this.a, required this.analytics});

  @override
  Widget build(BuildContext context) {
    final t = context.tokens;
    final upcoming = [...d.expiring7, ...d.expiring14].whereType<Map>().toList()
      ..sort((x, y) => '${x['membership_expiry_date']}'.compareTo('${y['membership_expiry_date']}'));
    // group by date
    final groups = <String, List<Map>>{};
    for (final m in upcoming) { groups.putIfAbsent('${m['membership_expiry_date']}'.substring(0, 10), () => []).add(m); }
    final pipeline = d.sumPlan(upcoming);

    Widget heroStat(String label, String value, {VoidCallback? onTap}) => Expanded(child: InkWell(
      onTap: onTap, borderRadius: BorderRadius.circular(12),
      child: Container(
        padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 9),
        decoration: BoxDecoration(color: Colors.white.withOpacity(0.14), borderRadius: BorderRadius.circular(12)),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          FittedBox(fit: BoxFit.scaleDown, alignment: Alignment.centerLeft, child: Text(value, style: GoogleFonts.spaceGrotesk(fontSize: 17, fontWeight: FontWeight.w800, color: Colors.white, height: 1))),
          const SizedBox(height: 3),
          Text(label, maxLines: 1, overflow: TextOverflow.ellipsis, style: GoogleFonts.poppins(fontSize: 10.5, color: Colors.white.withOpacity(0.8), fontWeight: FontWeight.w600)),
        ]),
      ),
    ));

    return Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
      // ── Hero ──
      Container(
        padding: const EdgeInsets.fromLTRB(18, 16, 18, 14),
        decoration: BoxDecoration(gradient: AppTheme.fireGradient, borderRadius: BorderRadius.circular(24), boxShadow: [BoxShadow(color: AppTheme.brand.withOpacity(0.3), blurRadius: 18, offset: const Offset(0, 8))]),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Text('COLLECTED THIS MONTH', style: GoogleFonts.poppins(fontSize: 10.5, fontWeight: FontWeight.w700, color: Colors.white.withOpacity(0.8), letterSpacing: 1)),
          const SizedBox(height: 4),
          Text(money(d.income), style: GoogleFonts.spaceGrotesk(fontSize: 34, fontWeight: FontWeight.w800, color: Colors.white, height: 1.05)),
          const SizedBox(height: 4),
          Text('Expense ${money(d.expense)} · Net ${money(d.income - d.expense)}', style: GoogleFonts.poppins(fontSize: 11.5, color: Colors.white.withOpacity(0.85), fontWeight: FontWeight.w500)),
          const SizedBox(height: 12),
          Row(children: [
            heroStat('Due to collect', money(d.due), onTap: a.openDue),
            const SizedBox(width: 8),
            heroStat('New members', '${d.newMembers.length}', onTap: () => showMemberListSheet(context, title: 'New this month', list: d.newMembers, color: AppTheme.brand, icon: Icons.person_add_rounded, onOpen: a.openMember, empty: 'No new members this month')),
            const SizedBox(width: 8),
            heroStat('Renewal pipeline', money(pipeline)),
          ]),
        ]),
      ),
      const SizedBox(height: 16),

      // ── Status strip ──
      Row(children: [
        _statusChip(context, 'Active', d.active, AppTheme.success, () => a.goToMembers('active')),
        const SizedBox(width: 8),
        _statusChip(context, '1–7 d', d.expiring7.length, AppTheme.warning, () => showMemberListSheet(context, title: 'Expiring in 1–7 days', list: d.expiring7, color: AppTheme.warning, icon: Icons.hourglass_bottom_rounded, onOpen: a.openMember)),
        const SizedBox(width: 8),
        _statusChip(context, '8–14 d', d.expiring14.length, AppTheme.info, () => showMemberListSheet(context, title: 'Expiring in 8–14 days', list: d.expiring14, color: AppTheme.info, icon: Icons.schedule_rounded, onOpen: a.openMember)),
        const SizedBox(width: 8),
        _statusChip(context, 'Expired', d.expiredCount, AppTheme.danger, () => showMemberListSheet(context, title: 'Expired members', list: d.expired, color: AppTheme.danger, icon: Icons.block_rounded, onOpen: a.openMember, empty: 'No expired members 🎉')),
      ]),
      const SizedBox(height: 18),

      // ── Timeline ──
      _sectionTitle(context, 'Next 14 days', trailing: Text('${upcoming.length} renewals', style: context.typo.bodySmall?.copyWith(color: t.textTertiary, fontWeight: FontWeight.w600))),
      if (groups.isEmpty)
        SurfaceCard(radius: 18, child: _empty(context, 'No plans expiring in the next 14 days'))
      else
        ...groups.entries.map((e) {
          final n = daysUntil(e.key) ?? 0;
          final color = n <= 7 ? AppTheme.warning : AppTheme.info;
          final dt = DateTime.tryParse(e.key);
          return IntrinsicHeight(child: Row(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
            // rail
            SizedBox(width: 44, child: Column(children: [
              Container(
                width: 36, padding: const EdgeInsets.symmetric(vertical: 5),
                decoration: BoxDecoration(color: color.withOpacity(0.12), borderRadius: BorderRadius.circular(10)),
                child: Column(children: [
                  Text(dt != null ? '${dt.day}' : '?', style: GoogleFonts.spaceGrotesk(fontSize: 15, fontWeight: FontWeight.w800, color: color, height: 1)),
                  Text(dt != null ? _mon(dt.month) : '', style: GoogleFonts.poppins(fontSize: 9, fontWeight: FontWeight.w700, color: color)),
                ]),
              ),
              Expanded(child: Container(width: 2, margin: const EdgeInsets.symmetric(vertical: 4), color: t.border)),
            ])),
            const SizedBox(width: 8),
            Expanded(child: Padding(
              padding: const EdgeInsets.only(bottom: 10),
              child: SurfaceCard(
                radius: 16, padding: const EdgeInsets.fromLTRB(10, 4, 10, 4),
                child: Column(children: [
                  Padding(padding: const EdgeInsets.fromLTRB(4, 6, 4, 2), child: Row(children: [
                    Text(n == 0 ? 'Today' : n == 1 ? 'Tomorrow' : 'In $n days', style: context.typo.labelMedium?.copyWith(fontWeight: FontWeight.w800, color: color)),
                    const Spacer(),
                    Text(money(d.sumPlan(e.value)), style: context.typo.bodySmall?.copyWith(fontWeight: FontWeight.w700, color: t.textSecondary)),
                  ])),
                  for (final m in e.value) memberRow(context, m, color, onTap: () => a.openMember(m), trailingOverride: '₹${m['plan_amount'] ?? 0}'),
                ]),
              ),
            )),
          ]));
        }),
      const SizedBox(height: 8),

      // ── Expired ──
      if (d.expired.isNotEmpty) ...[
        _sectionTitle(context, 'Expired', trailing: _viewAll(context, d.expired.length, () => showMemberListSheet(context, title: 'Expired members', list: d.expired, color: AppTheme.danger, icon: Icons.block_rounded, onOpen: a.openMember))),
        SurfaceCard(
          radius: 18, padding: const EdgeInsets.fromLTRB(10, 2, 10, 2),
          child: Column(children: [
            for (var i = 0; i < d.expired.take(4).length; i++) ...[
              if (i > 0) Divider(height: 1, color: t.border),
              memberRow(context, d.expired[i] as Map, AppTheme.danger, onTap: () => a.openMember(d.expired[i])),
            ],
          ]),
        ),
        const SizedBox(height: 16),
      ],

      if (d.plans.isNotEmpty) ...[
        _sectionTitle(context, 'Plan mix'),
        SurfaceCard(radius: 18, padding: const EdgeInsets.fromLTRB(14, 12, 14, 8), child: Column(children: [
          for (final p in d.plans.whereType<Map>()) _planBar(context, p, d.plans.fold<int>(0, (s, x) => s + (int.tryParse('${(x as Map)['member_count'] ?? 0}') ?? 0)), () => a.openPlan(Map<String, dynamic>.from(p))),
        ])),
        const SizedBox(height: 16),
      ],

      analyticsBlock(context, analytics),
    ]);
  }

  static String _mon(int m) => const ['JAN', 'FEB', 'MAR', 'APR', 'MAY', 'JUN', 'JUL', 'AUG', 'SEP', 'OCT', 'NOV', 'DEC'][m - 1];

  Widget _statusChip(BuildContext context, String label, int n, Color color, VoidCallback onTap) => Expanded(child: Pressable(
    radius: 14, onTap: onTap,
    child: Container(
      padding: const EdgeInsets.symmetric(vertical: 9),
      decoration: BoxDecoration(color: context.tokens.surface, borderRadius: BorderRadius.circular(14), border: Border.all(color: context.tokens.border)),
      child: Column(children: [
        Text('$n', style: GoogleFonts.spaceGrotesk(fontSize: 17, fontWeight: FontWeight.w800, color: color, height: 1)),
        const SizedBox(height: 3),
        Text(label, style: context.typo.bodySmall?.copyWith(fontSize: 10.5, color: context.tokens.textTertiary, fontWeight: FontWeight.w600)),
      ]),
    ),
  ));

  Widget _planBar(BuildContext context, Map p, int total, VoidCallback onTap) {
    final n = int.tryParse('${p['member_count'] ?? 0}') ?? 0;
    final f = total > 0 ? n / total : 0.0;
    return InkWell(onTap: onTap, child: Padding(
      padding: const EdgeInsets.only(bottom: 10),
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Row(children: [
          Expanded(child: Text((p['title'] ?? '').toString(), maxLines: 1, overflow: TextOverflow.ellipsis, style: context.typo.labelMedium?.copyWith(fontWeight: FontWeight.w700))),
          Text('$n', style: GoogleFonts.spaceGrotesk(fontSize: 13, fontWeight: FontWeight.w800, color: AppTheme.brand)),
          Text('  ·  ₹${p['amount']}', style: context.typo.bodySmall?.copyWith(fontSize: 10.5, color: context.tokens.textTertiary)),
        ]),
        const SizedBox(height: 5),
        ClipRRect(borderRadius: BorderRadius.circular(6), child: LinearProgressIndicator(value: f, minHeight: 6, backgroundColor: context.tokens.surfaceAlt, valueColor: const AlwaysStoppedAnimation(AppTheme.brand))),
      ]),
    ));
  }
}
