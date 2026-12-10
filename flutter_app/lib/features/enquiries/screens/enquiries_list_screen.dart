import 'dart:async';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:google_fonts/google_fonts.dart';
import 'package:url_launcher/url_launcher.dart';
import 'package:gymxbook/core/widgets/ui.dart';
import 'package:gymxbook/core/providers/permission_provider.dart';
import 'package:gymxbook/features/enquiries/models/enquiry.dart';
import 'package:gymxbook/features/enquiries/providers/enquiries_provider.dart';
import 'package:gymxbook/features/enquiries/screens/enquiry_detail_screen.dart';
import 'package:gymxbook/features/enquiries/screens/enquiry_form_screen.dart';
import 'package:gymxbook/features/enquiries/widgets/enquiry_widgets.dart';
import 'package:gymxbook/features/enquiries/widgets/followup_sheet.dart';
import 'package:gymxbook/features/enquiries/widgets/after_contact_watcher.dart';

/// Leads / enquiries pipeline. Lives inside MainShell (title comes from the
/// shell app bar) exactly like MembersListScreen.
class EnquiriesListScreen extends ConsumerStatefulWidget {
  /// Optional initial "due" filter (used by the follow-up push notification).
  final String? initialDue;
  const EnquiriesListScreen({super.key, this.initialDue});

  @override
  ConsumerState<EnquiriesListScreen> createState() => _EnquiriesListScreenState();
}

class _EnquiriesListScreenState extends ConsumerState<EnquiriesListScreen> {
  final _searchCtrl = TextEditingController();
  final _scrollCtrl = ScrollController();
  Timer? _debounce;

  @override
  void initState() {
    super.initState();
    _scrollCtrl.addListener(_onScroll);
    WidgetsBinding.instance.addPostFrameCallback((_) {
      final n = ref.read(enquiriesProvider.notifier);
      n.load(due: widget.initialDue ?? '');
      n.loadStats();
    });
  }

  @override
  void dispose() {
    _debounce?.cancel();
    _searchCtrl.dispose();
    _scrollCtrl.dispose();
    super.dispose();
  }

  void _onScroll() {
    if (_scrollCtrl.position.pixels >= _scrollCtrl.position.maxScrollExtent - 300) {
      ref.read(enquiriesProvider.notifier).loadMore();
    }
  }

  void _onSearch(String v) {
    _debounce?.cancel();
    _debounce = Timer(const Duration(milliseconds: 350), () {
      ref.read(enquiriesProvider.notifier).load(search: v.trim());
    });
    setState(() {});
  }

  Future<void> _openAdd() async {
    HapticFeedback.lightImpact();
    final created = await Navigator.push<Enquiry>(context, MaterialPageRoute(builder: (_) => const EnquiryFormScreen()));
    if (created != null && mounted) {
      Navigator.push(context, MaterialPageRoute(builder: (_) => EnquiryDetailScreen(enquiryId: created.id, initial: created)));
    }
  }

  void _openDetail(Enquiry e) {
    HapticFeedback.selectionClick();
    Navigator.push(context, MaterialPageRoute(builder: (_) => EnquiryDetailScreen(enquiryId: e.id, initial: e)));
  }

  @override
  Widget build(BuildContext context) {
    final state = ref.watch(enquiriesProvider);
    final perms = ref.watch(permissionProvider);
    final canCreate = perms.can('enquiries.create');
    final t = context.tokens;

    return Scaffold(
      body: RefreshIndicator(
        color: AppTheme.brand,
        onRefresh: () => ref.read(enquiriesProvider.notifier).refreshAll(),
        child: CustomScrollView(
          controller: _scrollCtrl,
          physics: const AlwaysScrollableScrollPhysics(parent: BouncingScrollPhysics()),
          slivers: [
            // ── Pipeline summary ─────────────────────────────────────
            SliverToBoxAdapter(child: _PipelineHeader(state: state)),

            // ── Search ──────────────────────────────────────────────
            SliverToBoxAdapter(
              child: Padding(
                padding: const EdgeInsets.fromLTRB(16, 4, 16, 8),
                child: Row(children: [
                  Expanded(
                    child: Container(
                      height: 50,
                      decoration: BoxDecoration(
                        color: t.surface,
                        borderRadius: BorderRadius.circular(16),
                        border: Border.all(color: t.border),
                        boxShadow: context.subtleShadow,
                      ),
                      child: TextField(
                        controller: _searchCtrl,
                        onChanged: _onSearch,
                        decoration: InputDecoration(
                          filled: false,
                          border: InputBorder.none,
                          enabledBorder: InputBorder.none,
                          focusedBorder: InputBorder.none,
                          contentPadding: const EdgeInsets.symmetric(vertical: 14),
                          hintText: 'Search name or phone…',
                          prefixIcon: const Icon(Icons.search_rounded, size: 21),
                          suffixIcon: _searchCtrl.text.isNotEmpty
                              ? IconButton(
                                  icon: const Icon(Icons.close_rounded, size: 18),
                                  onPressed: () {
                                    _searchCtrl.clear();
                                    ref.read(enquiriesProvider.notifier).load(search: '');
                                    setState(() {});
                                  })
                              : null,
                        ),
                      ),
                    ),
                  ),
                  const SizedBox(width: 10),
                  _FilterButton(count: state.activeFilterCount, onTap: () => _openFilters(state)),
                ]),
              ),
            ),

            // ── Quick due chips ─────────────────────────────────────
            SliverToBoxAdapter(child: _DueChips(state: state)),

            // ── Count strip ─────────────────────────────────────────
            if (!state.isLoading && state.error == null)
              SliverToBoxAdapter(
                child: Padding(
                  padding: const EdgeInsets.fromLTRB(20, 6, 20, 6),
                  child: Row(children: [
                    Text(
                      '${state.enquiries.length}${state.total > state.enquiries.length ? ' of ${state.total}' : ''} ${state.total == 1 ? 'enquiry' : 'enquiries'}',
                      style: context.typo.bodySmall?.copyWith(color: t.textTertiary, fontWeight: FontWeight.w600),
                    ),
                    const Spacer(),
                    if (state.activeFilterCount > 0)
                      GestureDetector(
                        onTap: () => ref.read(enquiriesProvider.notifier).resetFilters(),
                        child: Container(
                          padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 5),
                          decoration: BoxDecoration(color: AppTheme.brand.withOpacity(0.12), borderRadius: BorderRadius.circular(20)),
                          child: Row(mainAxisSize: MainAxisSize.min, children: [
                            Text('Clear filters', style: context.typo.labelMedium?.copyWith(color: AppTheme.brand, fontWeight: FontWeight.w700)),
                            const SizedBox(width: 4),
                            const Icon(Icons.close_rounded, size: 13, color: AppTheme.brand),
                          ]),
                        ),
                      ),
                  ]),
                ),
              ),

            // ── List body ───────────────────────────────────────────
            if (state.isLoading)
              SliverPadding(
                padding: const EdgeInsets.fromLTRB(16, 2, 16, 96),
                sliver: SliverList.builder(
                  itemCount: 6,
                  itemBuilder: (_, __) => const Padding(padding: EdgeInsets.only(bottom: 10), child: _EnquiryCardSkeleton()),
                ),
              )
            else if (state.error != null)
              SliverFillRemaining(
                hasScrollBody: false,
                child: ErrorRetry(message: state.error!, onRetry: () => ref.read(enquiriesProvider.notifier).refreshAll()),
              )
            else if (state.enquiries.isEmpty)
              SliverFillRemaining(
                hasScrollBody: false,
                child: EmptyState(
                  icon: Icons.person_search_rounded,
                  title: state.activeFilterCount > 0 || state.search.isNotEmpty ? 'No matching enquiries' : 'No enquiries yet',
                  subtitle: state.activeFilterCount > 0 || state.search.isNotEmpty
                      ? 'Try a different search or clear the filters.'
                      : 'Log walk-ins, calls and Instagram leads here and never miss a follow-up.',
                  actionLabel: canCreate && state.activeFilterCount == 0 && state.search.isEmpty ? 'Add enquiry' : null,
                  onAction: canCreate ? _openAdd : null,
                ),
              )
            else
              SliverPadding(
                padding: const EdgeInsets.fromLTRB(16, 2, 16, 96),
                sliver: SliverList.builder(
                  itemCount: state.enquiries.length + (state.isLoadingMore ? 1 : 0),
                  itemBuilder: (context, i) {
                    if (i >= state.enquiries.length) {
                      return const Padding(
                        padding: EdgeInsets.symmetric(vertical: 18),
                        child: Center(child: SizedBox(width: 22, height: 22, child: CircularProgressIndicator(strokeWidth: 2.2))),
                      );
                    }
                    final e = state.enquiries[i];
                    return FadeInUp(
                      delayMs: (i * 35).clamp(0, 280),
                      child: Padding(
                        padding: const EdgeInsets.only(bottom: 10),
                        child: EnquiryCard(enquiry: e, onTap: () => _openDetail(e)),
                      ),
                    );
                  },
                ),
              ),
          ],
        ),
      ),
      floatingActionButtonLocation: const AboveNavFabLocation(),
      floatingActionButton: canCreate
          ? FloatingActionButton.extended(
              onPressed: _openAdd,
              backgroundColor: AppTheme.brand,
              foregroundColor: Colors.white,
              icon: const Icon(Icons.person_add_alt_1_rounded),
              label: const Text('New Enquiry', style: TextStyle(fontWeight: FontWeight.w700)),
            )
          : null,
    );
  }

  // ---------------------------------------------------------------- filters

  Future<void> _openFilters(EnquiriesState state) async {
    HapticFeedback.selectionClick();
    final meta = await ref.read(enquiryMetaProvider.future);
    if (!mounted) return;
    var status = state.status;
    var priority = state.priority;
    var source = state.source;
    var sort = state.sort;
    int? assignedTo = state.assignedTo;

    await showAppSheet(
      context,
      maxHeightFactor: 0.9,
      child: StatefulBuilder(builder: (ctx, setSheet) {
        Widget chips(String title, Map<String, String> items, String current, void Function(String) onPick, {bool allowAll = true, String allLabel = 'All', Color Function(String)? colorOf}) {
          return Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text(title, style: ctx.typo.labelSmall?.copyWith(letterSpacing: 1.1)),
            const SizedBox(height: 8),
            Wrap(spacing: 8, runSpacing: 8, children: [
              if (allowAll) FilterPill(label: allLabel, selected: current.isEmpty, onTap: () => setSheet(() => onPick(''))),
              for (final e in items.entries)
                FilterPill(
                  label: e.value,
                  selected: current == e.key,
                  color: colorOf?.call(e.key),
                  onTap: () => setSheet(() => onPick(e.key)),
                ),
            ]),
            const SizedBox(height: 18),
          ]);
        }

        final statusItems = <String, String>{'open': 'All open', 'all': 'Everything', ...meta.statuses};

        return Column(mainAxisSize: MainAxisSize.min, children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(20, 4, 12, 0),
            child: Row(children: [
              Text('Filter & sort', style: ctx.typo.titleLarge),
              const Spacer(),
              TextButton(
                onPressed: () => setSheet(() {
                  status = 'open';
                  priority = '';
                  source = '';
                  sort = 'followup';
                  assignedTo = null;
                }),
                child: const Text('Reset'),
              ),
            ]),
          ),
          Flexible(
            child: SingleChildScrollView(
          padding: const EdgeInsets.fromLTRB(20, 8, 20, 8),
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, mainAxisSize: MainAxisSize.min, children: [
            chips('STATUS', statusItems, status, (v) => status = v.isEmpty ? 'open' : v, allowAll: false, colorOf: (k) => k == 'open' || k == 'all' ? AppTheme.brand : EnquiryCatalog.statusColor(k)),
            chips('PRIORITY', meta.priorities, priority, (v) => priority = v, colorOf: EnquiryCatalog.priorityColor),
            chips('SOURCE', meta.sources, source, (v) => source = v),
            if (meta.staff.isNotEmpty)
              chips(
                'ASSIGNED TO',
                {for (final s in meta.staff) s['id'].toString(): (s['name'] ?? '').toString()},
                assignedTo?.toString() ?? '',
                (v) => assignedTo = int.tryParse(v),
                allLabel: 'Anyone',
              ),
            chips('SORT', const {'followup': 'Follow-up due', 'recent': 'Newest first', 'name': 'Name A–Z'}, sort, (v) => sort = v.isEmpty ? 'followup' : v, allowAll: false),
          ]),
            ),
          ),
          // Pinned action bar (same treatment as the enquiry form's bottom bar).
          Container(
            padding: const EdgeInsets.fromLTRB(16, 10, 16, 12),
            decoration: BoxDecoration(border: Border(top: BorderSide(color: ctx.tokens.border))),
            child: FireButton(
              label: 'Apply filters',
              icon: Icons.check_rounded,
              onPressed: () {
                Navigator.pop(ctx);
                ref.read(enquiriesProvider.notifier).load(
                      status: status,
                      priority: priority,
                      source: source,
                      sort: sort,
                      assignedTo: assignedTo,
                      clearAssigned: assignedTo == null,
                    );
              },
            ),
          ),
        ]);
      }),
    );
  }
}

// ═══════════════════════════════════════════════════════════════════════════
//  Pipeline header (gradient hero + stat tiles)
// ═══════════════════════════════════════════════════════════════════════════
class _PipelineHeader extends ConsumerWidget {
  final EnquiriesState state;
  const _PipelineHeader({required this.state});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final s = state.stats;
    final n = ref.read(enquiriesProvider.notifier);
    final t = context.tokens;

    Widget tile(String label, int value, IconData icon, Color color, {String? due, String? status, String? priority}) {
      final selected = (due != null && state.due == due) || (status != null && state.status == status) || (priority != null && state.priority == priority);
      return Expanded(
        child: Pressable(
          radius: 18,
          onTap: () {
            HapticFeedback.selectionClick();
            if (due != null) n.load(due: selected ? '' : due, status: 'open', priority: '');
            if (status != null) n.load(status: selected ? 'open' : status, due: '', priority: '');
            if (priority != null) n.load(priority: selected ? '' : priority, due: '', status: 'open');
          },
          child: AnimatedContainer(
            duration: const Duration(milliseconds: 220),
            padding: const EdgeInsets.fromLTRB(12, 12, 12, 10),
            decoration: BoxDecoration(
              color: selected ? color.withOpacity(0.14) : t.surface,
              borderRadius: BorderRadius.circular(18),
              border: Border.all(color: selected ? color.withOpacity(0.6) : t.border, width: selected ? 1.4 : 1),
              boxShadow: context.subtleShadow,
            ),
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Row(children: [
                Container(
                  width: 30, height: 30,
                  decoration: BoxDecoration(color: color.withOpacity(0.14), borderRadius: BorderRadius.circular(10)),
                  child: Icon(icon, color: color, size: 16),
                ),
                const Spacer(),
                if (state.statsLoading)
                  SizedBox(width: 12, height: 12, child: CircularProgressIndicator(strokeWidth: 1.6, color: color.withOpacity(0.5))),
              ]),
              const SizedBox(height: 10),
              Text('$value', style: GoogleFonts.spaceGrotesk(fontSize: 22, fontWeight: FontWeight.w800, height: 1, color: t.text)),
              const SizedBox(height: 3),
              Text(label, maxLines: 1, overflow: TextOverflow.ellipsis, style: context.typo.bodySmall?.copyWith(color: t.textTertiary, fontWeight: FontWeight.w600, fontSize: 11)),
            ]),
          ),
        ),
      );
    }

    final rate = s.conversionRate;
    return Padding(
      padding: const EdgeInsets.fromLTRB(16, 8, 16, 6),
      child: Column(children: [
        // Hero
        Container(
          padding: const EdgeInsets.fromLTRB(18, 16, 16, 16),
          decoration: BoxDecoration(
            gradient: AppTheme.fireGradient,
            borderRadius: BorderRadius.circular(22),
            boxShadow: [BoxShadow(color: AppTheme.brand.withOpacity(0.28), blurRadius: 22, offset: const Offset(0, 10))],
          ),
          child: Row(children: [
            Expanded(
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Text('OPEN LEADS', style: GoogleFonts.poppins(fontSize: 10.5, fontWeight: FontWeight.w700, letterSpacing: 1.4, color: Colors.white.withOpacity(0.85))),
                const SizedBox(height: 4),
                Row(crossAxisAlignment: CrossAxisAlignment.end, children: [
                  Text('${s.open}', style: GoogleFonts.spaceGrotesk(fontSize: 38, fontWeight: FontWeight.w800, height: 1, color: Colors.white)),
                  const SizedBox(width: 10),
                  Padding(
                    padding: const EdgeInsets.only(bottom: 4),
                    child: Text('${s.thisMonth} new this month', style: GoogleFonts.poppins(fontSize: 12, fontWeight: FontWeight.w500, color: Colors.white.withOpacity(0.9))),
                  ),
                ]),
              ]),
            ),
            // Conversion ring
            SizedBox(
              width: 66, height: 66,
              child: Stack(alignment: Alignment.center, children: [
                SizedBox(
                  width: 66, height: 66,
                  child: CircularProgressIndicator(
                    value: (rate / 100).clamp(0.0, 1.0),
                    strokeWidth: 6,
                    backgroundColor: Colors.white.withOpacity(0.22),
                    valueColor: const AlwaysStoppedAnimation(Colors.white),
                  ),
                ),
                Column(mainAxisSize: MainAxisSize.min, children: [
                  Text('${rate.toStringAsFixed(rate >= 10 ? 0 : 1)}%', style: GoogleFonts.spaceGrotesk(fontSize: 15, fontWeight: FontWeight.w800, color: Colors.white, height: 1)),
                  Text('won', style: GoogleFonts.poppins(fontSize: 9, fontWeight: FontWeight.w600, color: Colors.white.withOpacity(0.85))),
                ]),
              ]),
            ),
          ]),
        ),
        const SizedBox(height: 10),
        Row(children: [
          tile('Due today', s.dueToday, Icons.today_rounded, AppTheme.warning, due: 'today'),
          const SizedBox(width: 8),
          tile('Overdue', s.overdue, Icons.alarm_rounded, AppTheme.danger, due: 'overdue'),
          const SizedBox(width: 8),
          tile('Hot', s.hot, Icons.local_fire_department_rounded, AppTheme.brand, priority: 'hot'),
          const SizedBox(width: 8),
          tile('On trial', s.trialActive, Icons.fitness_center_rounded, const Color(0xFF8B5CF6), status: 'trial'),
        ]),
      ]),
    );
  }
}

// ═══════════════════════════════════════════════════════════════════════════
//  Due chips row
// ═══════════════════════════════════════════════════════════════════════════
class _DueChips extends ConsumerWidget {
  final EnquiriesState state;
  const _DueChips({required this.state});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final n = ref.read(enquiriesProvider.notifier);
    const items = [
      ('', 'All', Icons.all_inclusive_rounded),
      ('today', 'Today', Icons.today_rounded),
      ('overdue', 'Overdue', Icons.alarm_rounded),
      ('upcoming', 'Upcoming', Icons.event_rounded),
      ('none', 'No follow-up', Icons.event_busy_rounded),
    ];
    return SizedBox(
      height: 40,
      child: ListView.separated(
        scrollDirection: Axis.horizontal,
        padding: const EdgeInsets.symmetric(horizontal: 16),
        itemCount: items.length,
        separatorBuilder: (_, __) => const SizedBox(width: 8),
        itemBuilder: (context, i) {
          final (key, label, icon) = items[i];
          final selected = state.due == key;
          return FilterPill(
            label: label,
            icon: icon,
            selected: selected,
            color: key == 'overdue' ? AppTheme.danger : (key == 'today' ? AppTheme.warning : AppTheme.brand),
            onTap: () {
              HapticFeedback.selectionClick();
              n.load(due: key, status: key.isEmpty ? state.status : 'open');
            },
          );
        },
      ),
    );
  }
}

class _FilterButton extends StatelessWidget {
  final int count;
  final VoidCallback onTap;
  const _FilterButton({required this.count, required this.onTap});

  @override
  Widget build(BuildContext context) {
    final t = context.tokens;
    final active = count > 0;
    return Pressable(
      radius: 16,
      onTap: onTap,
      child: Container(
        width: 50, height: 50,
        decoration: BoxDecoration(
          color: active ? AppTheme.brand : t.surface,
          borderRadius: BorderRadius.circular(16),
          border: Border.all(color: active ? AppTheme.brand : t.border),
          boxShadow: context.subtleShadow,
        ),
        child: Stack(alignment: Alignment.center, children: [
          Icon(Icons.tune_rounded, color: active ? Colors.white : t.textSecondary, size: 22),
          if (active)
            Positioned(
              top: 8, right: 8,
              child: Container(
                width: 16, height: 16,
                decoration: BoxDecoration(color: Colors.white, shape: BoxShape.circle, border: Border.all(color: AppTheme.brand, width: 1.5)),
                child: Center(child: Text('$count', style: GoogleFonts.poppins(fontSize: 9, fontWeight: FontWeight.w800, color: AppTheme.brand, height: 1))),
              ),
            ),
        ]),
      ),
    );
  }
}

// ═══════════════════════════════════════════════════════════════════════════
//  Enquiry card
// ═══════════════════════════════════════════════════════════════════════════
class EnquiryCard extends ConsumerWidget {
  final Enquiry enquiry;
  final VoidCallback onTap;
  const EnquiryCard({super.key, required this.enquiry, required this.onTap});

  /// Open dialer / WhatsApp; when the user returns to the app, pop the
  /// follow-up sheet right here so they can log the outcome without opening
  /// the detail page.
  Future<void> _contact(BuildContext context, WidgetRef ref, String url, String type) async {
    final canEdit = ref.read(permissionProvider).can('enquiries.edit');
    if (!canEdit || !enquiry.isOpen) {
      try {
        await launchUrl(Uri.parse(url), mode: LaunchMode.externalApplication);
      } catch (_) {}
      return;
    }
    final resumed = await AfterContactWatcher.launchAndWaitForResume(url);
    if (!context.mounted) return;
    if (!resumed) {
      Toast.error(context, 'Could not open app');
      return;
    }
    await showFollowupSheet(
      context,
      ref,
      enquiry,
      initialType: type,
      prompt: type == 'call' ? 'How did the call go? Log it here.' : 'Log what happened on WhatsApp.',
    );
  }

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final e = enquiry;
    final t = context.tokens;
    final accent = e.isOverdue ? AppTheme.danger : (e.isDueToday ? AppTheme.warning : e.statusColor);

    return SurfaceCard(
      onTap: onTap,
      padding: EdgeInsets.zero,
      radius: 20,
      child: ClipRRect(
        borderRadius: BorderRadius.circular(20),
        child: IntrinsicHeight(
          child: Row(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
            // Accent rail
            Container(width: 4, color: accent),
            Expanded(
              child: Padding(
                padding: const EdgeInsets.fromLTRB(12, 12, 10, 12),
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
                    Stack(clipBehavior: Clip.none, children: [
                      GxAvatar(name: e.name, size: 46, seed: e.id),
                      Positioned(
                        right: -4, bottom: -4,
                        child: Container(
                          width: 20, height: 20,
                          decoration: BoxDecoration(color: t.surface, shape: BoxShape.circle, border: Border.all(color: t.border)),
                          child: Icon(EnquiryCatalog.priorityIcon(e.priority), size: 12, color: e.priorityColor),
                        ),
                      ),
                    ]),
                    const SizedBox(width: 12),
                    Expanded(
                      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                        Row(children: [
                          Expanded(child: Text(e.name, maxLines: 1, overflow: TextOverflow.ellipsis, style: context.typo.titleMedium?.copyWith(fontWeight: FontWeight.w700))),
                          const SizedBox(width: 8),
                          StatusBadge(e.statusLabel, color: e.statusColor, icon: EnquiryCatalog.statusIcon(e.status)),
                        ]),
                        const SizedBox(height: 3),
                        Row(children: [
                          Icon(EnquiryCatalog.sourceIcon(e.source ?? ''), size: 13, color: t.textTertiary),
                          const SizedBox(width: 4),
                          Flexible(child: Text(e.sourceLabel, maxLines: 1, overflow: TextOverflow.ellipsis, style: context.typo.bodySmall?.copyWith(color: t.textTertiary))),
                          if (e.interestedPlanTitle != null) ...[
                            Text('  •  ', style: context.typo.bodySmall?.copyWith(color: t.textTertiary)),
                            Flexible(child: Text(e.interestedPlanTitle!, maxLines: 1, overflow: TextOverflow.ellipsis, style: context.typo.bodySmall?.copyWith(color: t.textSecondary, fontWeight: FontWeight.w600))),
                          ],
                        ]),
                      ]),
                    ),
                  ]),
                  const SizedBox(height: 10),
                  Row(children: [
                    Expanded(child: FollowupDueLabel(enquiry: e)),
                    if (e.assigneeName != null) ...[
                      Icon(Icons.person_pin_circle_rounded, size: 14, color: t.textTertiary),
                      const SizedBox(width: 3),
                      ConstrainedBox(
                        constraints: const BoxConstraints(maxWidth: 90),
                        child: Text(e.assigneeName!.split(' ').first, maxLines: 1, overflow: TextOverflow.ellipsis, style: context.typo.bodySmall?.copyWith(color: t.textTertiary, fontWeight: FontWeight.w600)),
                      ),
                      const SizedBox(width: 8),
                    ],
                    _MiniAction(icon: Icons.call_rounded, color: AppTheme.info, onTap: () => _contact(context, ref, e.callLink, 'call')),
                    const SizedBox(width: 6),
                    _MiniAction(icon: Icons.chat_rounded, color: const Color(0xFF25D366), onTap: () => _contact(context, ref, e.whatsappLink, 'whatsapp')),
                  ]),
                ]),
              ),
            ),
          ]),
        ),
      ),
    );
  }
}

/// Shimmer placeholder shaped like [EnquiryCard].
class _EnquiryCardSkeleton extends StatelessWidget {
  const _EnquiryCardSkeleton();

  @override
  Widget build(BuildContext context) {
    return SurfaceCard(
      padding: const EdgeInsets.fromLTRB(16, 12, 12, 12),
      radius: 20,
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Row(children: [
          const ShimmerBox(width: 46, height: 46, radius: 16),
          const SizedBox(width: 12),
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: const [
              Row(children: [Expanded(child: ShimmerBox(height: 14)), SizedBox(width: 40), ShimmerBox(width: 64, height: 20, radius: 10)]),
              SizedBox(height: 8),
              ShimmerBox(width: 150, height: 11),
            ]),
          ),
        ]),
        const SizedBox(height: 12),
        Row(children: const [
          ShimmerBox(width: 120, height: 12),
          Spacer(),
          ShimmerBox(width: 32, height: 32, radius: 10),
          SizedBox(width: 6),
          ShimmerBox(width: 32, height: 32, radius: 10),
        ]),
      ]),
    );
  }
}

class _MiniAction extends StatelessWidget {
  final IconData icon;
  final Color color;
  final VoidCallback onTap;
  const _MiniAction({required this.icon, required this.color, required this.onTap});

  @override
  Widget build(BuildContext context) {
    return Material(
      color: color.withOpacity(0.12),
      borderRadius: BorderRadius.circular(10),
      child: InkWell(
        borderRadius: BorderRadius.circular(10),
        onTap: () {
          HapticFeedback.selectionClick();
          onTap();
        },
        child: SizedBox(width: 32, height: 32, child: Icon(icon, size: 16, color: color)),
      ),
    );
  }
}
