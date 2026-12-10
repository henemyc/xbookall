import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:google_fonts/google_fonts.dart';
import 'package:intl/intl.dart';
import 'package:gymxbook/core/widgets/ui.dart';
import 'package:gymxbook/core/api/api_client.dart';
import 'package:gymxbook/features/auth/providers/auth_provider.dart';
import 'package:gymxbook/core/providers/permission_provider.dart';

class MembershipsScreen extends ConsumerStatefulWidget {
  const MembershipsScreen({super.key});
  @override
  ConsumerState<MembershipsScreen> createState() => _MembershipsScreenState();
}

/// Plan-level offer as returned by the API (`offer` block on each membership).
class PlanOffer {
  final int bonusDays;
  final String? label;
  final DateTime? from, to;
  final bool active;
  final String text;
  const PlanOffer({required this.bonusDays, this.label, this.from, this.to, required this.active, required this.text});

  static PlanOffer? fromPlan(Map? p) {
    final o = p?['offer'];
    if (o is! Map || (int.tryParse('${o['bonus_days']}') ?? 0) <= 0) return null;
    return PlanOffer(
      bonusDays: int.tryParse('${o['bonus_days']}') ?? 0,
      label: (o['label'] ?? '').toString().isEmpty ? null : o['label'].toString(),
      from: DateTime.tryParse('${o['from'] ?? ''}'),
      to: DateTime.tryParse('${o['to'] ?? ''}'),
      active: o['active'] == true,
      text: (o['text'] ?? '+${o['bonus_days']} days free').toString(),
    );
  }

  String get status {
    final today = DateTime.now();
    if (from != null && today.isBefore(DateTime(from!.year, from!.month, from!.day))) return 'Scheduled';
    if (to != null && today.isAfter(DateTime(to!.year, to!.month, to!.day, 23, 59, 59))) return 'Ended';
    return 'Live';
  }

  String get window {
    final f = DateFormat('d MMM');
    if (from == null && to == null) return 'Always on';
    return '${from != null ? f.format(from!) : ''}${from != null && to != null ? ' – ' : ''}${to != null ? 'till ${f.format(to!)}' : ''}';
  }
}

class _MembershipsScreenState extends ConsumerState<MembershipsScreen> {
  List plans = [];
  bool loading = true;
  String? error;

  @override
  void initState() { super.initState(); _load(); }

  Future<void> _load() async {
    setState(() { loading = true; error = null; });
    try {
      final res = await ref.read(apiClientProvider).getMemberships();
      List all = res['memberships'] ?? [];
      if (mounted) setState(() { plans = all; loading = false; });
    } catch (e) { if (mounted) setState(() { error = _friendly(e); loading = false; }); }
  }

  String _friendly(dynamic e) {
    try { final m = (e as dynamic).response?.data; if (m is Map && m['error'] is String) return m['error']; } catch (_) {}
    final m = e.toString();
    if (m.contains('connection') || m.contains('SocketException')) return 'No internet';
    if (m.contains('401')) return 'Session expired';
    return 'Failed to load';
  }

  @override
  Widget build(BuildContext context) {
    final perms = ref.watch(permissionProvider);
    final canCreate = perms.can('plans.create');
    final canEdit = perms.can('plans.edit');
    final canDelete = perms.can('plans.delete');
    return Scaffold(
      body: loading
          ? const SkeletonList()
          : error != null
              ? ErrorRetry(message: error!, onRetry: _load)
              : plans.isEmpty
                  ? EmptyState(icon: Icons.card_membership_rounded, title: 'No plans yet', subtitle: canCreate ? 'Create membership plans for your gym' : 'No plans available for your role', actionLabel: canCreate ? 'Add Plan' : null, onAction: canCreate ? _showAdd : null)
                  : RefreshIndicator(
                      color: AppTheme.brand,
                      onRefresh: _load,
                      child: ListView.separated(
                        padding: EdgeInsets.fromLTRB(16, 8, 16, context.navSpace + 16),
                        itemCount: plans.length,
                        separatorBuilder: (_, __) => const SizedBox(height: 12),
                        itemBuilder: (ctx, i) {
                          final p = plans[i];
                          final color = AppTheme.categoryColors[i % AppTheme.categoryColors.length];
                          final offer = PlanOffer.fromPlan(p);
                          return FadeInUp(delayMs: (i * 24).clamp(0, 240), offset: 10, child: SurfaceCard(
                            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                              Row(children: [
                                IconBadge(Icons.card_membership_rounded, color: color, size: 42),
                                const SizedBox(width: 12),
                                Expanded(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                                  Text(p['title'] ?? '', style: context.typo.titleMedium),
                                  Text('${p['package'] ?? ''} • ${p['member_count'] ?? 0} members', style: context.typo.bodySmall?.copyWith(color: context.tokens.textTertiary)),
                                ])),
                                Text('₹${p['amount']}', style: GoogleFonts.spaceGrotesk(fontSize: 18, fontWeight: FontWeight.w700, color: color)),
                              ]),
                              if (offer != null) ...[const SizedBox(height: 10), _OfferChip(offer: offer)],
                              if (p['notes'] != null && p['notes'].toString().isNotEmpty) ...[const SizedBox(height: 10), Text(p['notes'], style: context.typo.bodySmall?.copyWith(color: context.tokens.textTertiary))],
                              if (canEdit || canDelete) ...[
                                const SizedBox(height: 14),
                                Row(children: [
                                  if (canEdit) Expanded(child: OutlinedButton.icon(onPressed: () => _showEdit(p), icon: const Icon(Icons.edit_rounded, size: 16), label: const Text('Edit'))),
                                  if (canEdit && canDelete) const SizedBox(width: 10),
                                  if (canDelete) Expanded(child: OutlinedButton.icon(style: OutlinedButton.styleFrom(foregroundColor: AppTheme.danger, side: const BorderSide(color: AppTheme.danger)), onPressed: () => _delete(p), icon: const Icon(Icons.delete_rounded, size: 16), label: const Text('Delete'))),
                                ]),
                              ],
                            ]),
                          ));
                        },
                      ),
                    ),
      floatingActionButtonLocation: const AboveNavFabLocation(),
      floatingActionButton: canCreate ? FloatingActionButton.extended(onPressed: _showAdd, icon: const Icon(Icons.add_rounded), label: const Text('Add Plan', style: TextStyle(fontWeight: FontWeight.w700)), backgroundColor: AppTheme.brand) : null,
    );
  }

  void _showAdd() => _planSheet('Add Plan', null, 'Add', (data) => ref.read(apiClientProvider).createMembership(data));

  void _showEdit(Map p) => _planSheet('Edit Plan', p, 'Update', (data) => ref.read(apiClientProvider).updateMembership(p['id'], data));

  // Package options → stored string value. Number = months for auto-expiry.
  static const _packageOptions = [
    ('weekly', 'Weekly'),
    ('monthly', 'Monthly (1 month)'),
    ('2', 'Bi-Monthly (2 months)'),
    ('quarterly', 'Quarterly (3 months)'),
    ('half yearly', 'Half-Yearly (6 months)'),
    ('yearly', 'Yearly (12 months)'),
  ];

  void _planSheet(String title, Map? p, String btn, Future<void> Function(Map<String, dynamic> data) action) {
    final t = TextEditingController(text: p?['title']?.toString() ?? '');
    final a = TextEditingController(text: p?['amount']?.toString() ?? '');
    final notes = TextEditingController(text: p?['notes']?.toString() ?? '');

    // Offer fields
    final bonusCtrl = TextEditingController(text: (int.tryParse('${p?['offer_bonus_days'] ?? 0}') ?? 0) > 0 ? '${p?['offer_bonus_days']}' : '');
    final labelCtrl = TextEditingController(text: p?['offer_label']?.toString() ?? '');
    DateTime? from = DateTime.tryParse('${p?['offer_from'] ?? ''}');
    DateTime? to = DateTime.tryParse('${p?['offer_to'] ?? ''}');
    bool offerOn = bonusCtrl.text.isNotEmpty;

    // Normalise the incoming package value to one of the known options.
    String pkg = (p?['package']?.toString() ?? 'monthly').trim().toLowerCase();
    final known = _packageOptions.map((e) => e.$1).toSet();
    if (!known.contains(pkg)) {
      if (pkg.contains('year') && !pkg.contains('half')) pkg = 'yearly';
      else if (pkg.contains('half') || pkg == '6') pkg = 'half yearly';
      else if (pkg.contains('quarter') || pkg == '3') pkg = 'quarterly';
      else if (pkg == '2') pkg = '2';
      else if (pkg.contains('week')) pkg = 'weekly';
      else pkg = 'monthly';
    }

    final df = DateFormat('d MMM yyyy');
    String preview() {
      final d = int.tryParse(bonusCtrl.text) ?? 0;
      if (d <= 0) return '';
      final free = d % 30 == 0 ? '+${d ~/ 30} month${d > 30 ? 's' : ''} free' : '+$d days free';
      final win = from == null && to == null ? 'always on' : '${from != null ? 'from ${df.format(from!)}' : ''}${from != null && to != null ? ' ' : ''}${to != null ? 'till ${df.format(to!)}' : ''}';
      return '$free · $win';
    }

    showAppSheet(context, child: StatefulBuilder(builder: (ctx, setSheet) {
      final tk = context.tokens;
      Future<void> pickDate(bool isFrom) async {
        final init = (isFrom ? from : to) ?? DateTime.now();
        final d = await showDatePicker(context: ctx, initialDate: init, firstDate: DateTime(2024), lastDate: DateTime(2035));
        if (d == null) return;
        setSheet(() { if (isFrom) { from = d; if (to != null && to!.isBefore(d)) to = null; } else { to = d; } });
      }
      Widget dateBtn(String label, DateTime? v, bool isFrom) => Expanded(child: OutlinedButton.icon(
        onPressed: () => pickDate(isFrom),
        onLongPress: v == null ? null : () => setSheet(() { if (isFrom) from = null; else to = null; }),
        icon: const Icon(Icons.event_rounded, size: 16),
        label: Text(v == null ? label : df.format(v), overflow: TextOverflow.ellipsis),
      ));

      return SingleChildScrollView(
        padding: EdgeInsets.fromLTRB(20, 8, 20, 20 + MediaQuery.of(ctx).viewInsets.bottom),
        child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.start, children: [
          Row(children: [IconBadge(Icons.card_membership_rounded, color: AppTheme.brand), const SizedBox(width: 12), Text(title, style: context.typo.titleLarge)]),
          const SizedBox(height: 18),
          TextField(controller: t, decoration: const InputDecoration(labelText: 'Title*')),
          const SizedBox(height: 12),
          TextField(controller: a, decoration: const InputDecoration(labelText: 'Amount*', prefixText: '₹ '), keyboardType: TextInputType.number),
          const SizedBox(height: 12),
          DropdownButtonFormField<String>(
            value: pkg,
            decoration: const InputDecoration(labelText: 'Package', prefixIcon: Icon(Icons.event_repeat_rounded)),
            items: _packageOptions.map((o) => DropdownMenuItem(value: o.$1, child: Text(o.$2))).toList(),
            onChanged: (v) => setSheet(() => pkg = v ?? 'monthly'),
          ),
          const SizedBox(height: 12),
          TextField(controller: notes, decoration: const InputDecoration(labelText: 'Notes (optional)'), maxLines: 2),
          const SizedBox(height: 16),

          // ── Offer ──
          Container(
            padding: const EdgeInsets.all(14),
            decoration: BoxDecoration(
              color: AppTheme.brand.withOpacity(0.06),
              borderRadius: BorderRadius.circular(16),
              border: Border.all(color: AppTheme.brand.withOpacity(0.25)),
            ),
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Row(children: [
                const Icon(Icons.card_giftcard_rounded, color: AppTheme.brand, size: 20),
                const SizedBox(width: 8),
                Expanded(child: Text('Offer', style: context.typo.titleSmall?.copyWith(fontWeight: FontWeight.w800))),
                Switch.adaptive(value: offerOn, activeColor: AppTheme.brand, onChanged: (v) => setSheet(() => offerOn = v)),
              ]),
              Text('e.g. 1 month plan → +15 days free. Added to expiry automatically when a member joins or renews on this plan.',
                  style: context.typo.bodySmall?.copyWith(color: tk.textSecondary, height: 1.35)),
              if (offerOn) ...[
                const SizedBox(height: 12),
                TextField(
                  controller: bonusCtrl,
                  keyboardType: TextInputType.number,
                  decoration: const InputDecoration(labelText: 'Bonus days*', hintText: '15', suffixText: 'days'),
                  onChanged: (_) => setSheet(() {}),
                ),
                const SizedBox(height: 8),
                Wrap(spacing: 8, children: [
                  for (final q in const [(7, '+7 days'), (15, '+15 days'), (30, '+1 month'), (60, '+2 months')])
                    ActionChip(label: Text(q.$2), onPressed: () => setSheet(() => bonusCtrl.text = '${q.$1}'), visualDensity: VisualDensity.compact),
                ]),
                const SizedBox(height: 12),
                TextField(controller: labelCtrl, decoration: const InputDecoration(labelText: 'Offer name (optional)', hintText: 'Diwali Offer'), maxLength: 60),
                Row(children: [dateBtn('Valid from', from, true), const SizedBox(width: 10), dateBtn('Valid till', to, false)]),
                Text('Leave dates empty to keep it always on · long-press a date to clear', style: context.typo.labelSmall?.copyWith(color: tk.textTertiary)),
                if (preview().isNotEmpty) ...[
                  const SizedBox(height: 8),
                  Text(preview(), style: context.typo.bodySmall?.copyWith(color: AppTheme.brand, fontWeight: FontWeight.w700)),
                ],
              ],
            ]),
          ),

          const SizedBox(height: 20),
          FireButton(label: btn, onPressed: () async {
            final bonus = offerOn ? (int.tryParse(bonusCtrl.text) ?? 0) : 0;
            if (offerOn && bonus <= 0) { Toast.error(context, 'Enter bonus days or turn the offer off'); return; }
            final data = <String, dynamic>{
              'title': t.text.trim(),
              'package': pkg,
              'amount': double.tryParse(a.text) ?? 0,
              'notes': notes.text.trim(),
              'offer_bonus_days': bonus,
              'offer_label': bonus > 0 ? labelCtrl.text.trim() : '',
              'offer_from': bonus > 0 && from != null ? DateFormat('yyyy-MM-dd').format(from!) : '',
              'offer_to': bonus > 0 && to != null ? DateFormat('yyyy-MM-dd').format(to!) : '',
            };
            try { await action(data); if (mounted) Navigator.pop(context); _load(); if (mounted) Toast.success(context, 'Saved'); } catch (e) { Toast.error(context, _friendly(e)); }
          }),
        ]),
      );
    }));
  }

  Future<void> _delete(Map p) async {
    final ok = await showDialog<bool>(context: context, builder: (ctx) => AlertDialog(title: const Text('Delete Plan?'), content: const Text('If members are on this plan, deletion will fail.'), actions: [TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Cancel')), ElevatedButton(style: ElevatedButton.styleFrom(backgroundColor: AppTheme.danger), onPressed: () => Navigator.pop(ctx, true), child: const Text('Delete'))]));
    if (ok != true) return;
    try {
      await ref.read(apiClientProvider).deleteMembership(p['id']);
      _load();
      if (mounted) Toast.success(context, 'Deleted');
    } catch (e) {
      if (mounted) Toast.error(context, _friendly(e));
    }
  }
}

/// Small gift chip used on plan cards and plan pickers.
class _OfferChip extends StatelessWidget {
  final PlanOffer offer;
  const _OfferChip({required this.offer});
  @override
  Widget build(BuildContext context) {
    final live = offer.status == 'Live';
    final c = live ? AppTheme.brand : context.tokens.textTertiary;
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
      decoration: BoxDecoration(color: c.withOpacity(0.10), borderRadius: BorderRadius.circular(10), border: Border.all(color: c.withOpacity(0.35), style: BorderStyle.solid)),
      child: Row(mainAxisSize: MainAxisSize.min, children: [
        Icon(Icons.card_giftcard_rounded, size: 14, color: c),
        const SizedBox(width: 6),
        Flexible(child: Text('${offer.text} · ${offer.window}${live ? '' : ' · ${offer.status}'}', maxLines: 1, overflow: TextOverflow.ellipsis,
            style: context.typo.labelMedium?.copyWith(color: c, fontWeight: FontWeight.w700))),
      ]),
    );
  }
}
