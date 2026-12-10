import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:google_fonts/google_fonts.dart';
import 'package:url_launcher/url_launcher.dart';
import 'package:gymxbook/core/widgets/ui.dart';
import 'package:gymxbook/core/providers/permission_provider.dart';
import 'package:gymxbook/features/enquiries/models/enquiry.dart';
import 'package:gymxbook/features/enquiries/providers/enquiries_provider.dart';
import 'package:gymxbook/features/enquiries/screens/enquiry_form_screen.dart';
import 'package:gymxbook/features/enquiries/widgets/enquiry_widgets.dart';
import 'package:gymxbook/features/enquiries/widgets/followup_sheet.dart';
import 'package:gymxbook/features/enquiries/widgets/after_contact_watcher.dart';
import 'package:gymxbook/features/members/screens/add_member_screen.dart';

class EnquiryDetailScreen extends ConsumerStatefulWidget {
  final int enquiryId;
  final Enquiry? initial;
  const EnquiryDetailScreen({super.key, required this.enquiryId, this.initial});

  @override
  ConsumerState<EnquiryDetailScreen> createState() => _EnquiryDetailScreenState();
}

class _EnquiryDetailScreenState extends ConsumerState<EnquiryDetailScreen> {
  Enquiry? _e;
  bool _loading = true;
  String? _error;
  bool _busy = false;

  @override
  void initState() {
    super.initState();
    _e = widget.initial;
    _loading = _e == null;
    _load();
  }

  Future<void> _load() async {
    try {
      final e = await ref.read(enquiriesProvider.notifier).fetch(widget.enquiryId);
      if (!mounted) return;
      setState(() {
        _e = e;
        _loading = false;
        _error = null;
      });
    } catch (err) {
      if (!mounted) return;
      setState(() {
        _loading = false;
        if (_e == null) _error = enquiryErrorMessage(err);
      });
    }
  }

  Future<void> _run(Future<Enquiry> Function() action, {String? success}) async {
    if (_busy) return;
    setState(() => _busy = true);
    try {
      final e = await action();
      if (!mounted) return;
      setState(() => _e = e);
      HapticFeedback.mediumImpact();
      if (success != null) Toast.success(context, success);
    } catch (err) {
      if (mounted) Toast.error(context, enquiryErrorMessage(err));
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _launch(String url) async {
    try {
      await launchUrl(Uri.parse(url), mode: LaunchMode.externalApplication);
    } catch (_) {
      if (mounted) Toast.error(context, 'Could not open app');
    }
  }

  // ---------------------------------------------------------------- actions

  Future<void> _edit() async {
    final saved = await Navigator.push<Enquiry>(context, MaterialPageRoute(builder: (_) => EnquiryFormScreen(existing: _e)));
    if (saved != null && mounted) setState(() => _e = saved);
  }

  Future<void> _delete() async {
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Delete enquiry?'),
        content: Text('${_e!.name} and all follow-up history will be removed.'),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Cancel')),
          TextButton(onPressed: () => Navigator.pop(ctx, true), style: TextButton.styleFrom(foregroundColor: AppTheme.danger), child: const Text('Delete')),
        ],
      ),
    );
    if (ok != true) return;
    try {
      await ref.read(enquiriesProvider.notifier).delete(_e!.id);
      if (!mounted) return;
      Toast.success(context, 'Enquiry deleted');
      Navigator.pop(context);
    } catch (err) {
      if (mounted) Toast.error(context, enquiryErrorMessage(err));
    }
  }

  Future<void> _logFollowup({String type = 'call', String? prompt}) async {
    if (_busy) return;
    final updated = await showFollowupSheet(context, ref, _e!, initialType: type, prompt: prompt);
    if (updated != null && mounted) setState(() => _e = updated);
  }

  /// Call / WhatsApp from the detail page: when the user comes back to the
  /// app, ask for the outcome right away (only for open leads with permission).
  Future<void> _contact(String url, String type) async {
    final canEdit = ref.read(permissionProvider).can('enquiries.edit');
    if (!canEdit || !(_e?.isOpen ?? false)) {
      await _launch(url);
      return;
    }
    final resumed = await AfterContactWatcher.launchAndWaitForResume(url);
    if (!mounted) return;
    if (resumed) {
      await _logFollowup(type: type, prompt: type == 'call' ? 'How did the call go? Log it here.' : 'Log what happened on WhatsApp.');
    } else {
      Toast.error(context, 'Could not open app');
    }
  }

  Future<void> _changeStatus() async {
    final meta = await ref.read(enquiryMetaProvider.future);
    if (!mounted) return;
    final result = await showAppSheet<Map<String, dynamic>>(context, maxHeightFactor: 0.92, child: _StatusSheet(enquiry: _e!, meta: meta));
    if (result == null) return;
    await _run(() => ref.read(enquiriesProvider.notifier).setStatus(_e!.id, result), success: 'Status updated');
  }

  Future<void> _assign() async {
    final meta = await ref.read(enquiryMetaProvider.future);
    if (!mounted) return;
    if (meta.staff.isEmpty) {
      Toast.info(context, 'No staff or trainers to assign yet');
      return;
    }
    final picked = await showAppSheet<_AssignResult>(context, maxHeightFactor: 0.85, child: _AssignSheet(enquiry: _e!, meta: meta));
    if (picked == null) return;
    await _run(() => ref.read(enquiriesProvider.notifier).assign(_e!.id, picked.userId), success: picked.userId == null ? 'Unassigned' : 'Assigned');
  }

  Future<void> _convert() async {
    if (_busy) return;
    setState(() => _busy = true);
    Map<String, dynamic> prefill;
    try {
      prefill = await ref.read(enquiriesProvider.notifier).convertPrefill(_e!.id);
    } catch (err) {
      if (mounted) {
        Toast.error(context, enquiryErrorMessage(err));
        setState(() => _busy = false);
      }
      return;
    }
    if (!mounted) return;
    setState(() => _busy = false);
    final created = await Navigator.push<bool>(
      context,
      MaterialPageRoute(builder: (_) => AddMemberScreen(prefill: prefill, enquiryId: _e!.id)),
    );
    if (created == true && mounted) {
      await _load();
      ref.read(enquiriesProvider.notifier).loadStats();
    }
  }

  // ---------------------------------------------------------------- build

  @override
  Widget build(BuildContext context) {
    final perms = ref.watch(permissionProvider);
    final canEdit = perms.can('enquiries.edit');
    final canDelete = perms.can('enquiries.delete');
    final canConvert = canEdit && perms.can('members.create');
    final e = _e;
    final t = context.tokens;

    if (e == null) {
      return Scaffold(
        appBar: AppBar(title: const Text('Enquiry')),
        body: _loading ? const SkeletonList(count: 4) : ErrorRetry(message: _error ?? 'Failed to load', onRetry: _load),
      );
    }

    return Scaffold(
      body: RefreshIndicator(
        color: AppTheme.brand,
        edgeOffset: 200,
        onRefresh: _load,
        child: CustomScrollView(
          physics: const AlwaysScrollableScrollPhysics(parent: BouncingScrollPhysics()),
          slivers: [
            SliverAppBar(
              pinned: true,
              expandedHeight: 200,
              backgroundColor: e.isConverted ? AppTheme.success : (e.isLost ? const Color(0xFF475569) : AppTheme.brand),
              surfaceTintColor: Colors.transparent,
              foregroundColor: Colors.white,
              actions: [
                if (canEdit) IconButton(tooltip: 'Edit', onPressed: _edit, icon: const Icon(Icons.edit_rounded)),
                if (canDelete)
                  PopupMenuButton<String>(
                    onSelected: (v) {
                      if (v == 'delete') _delete();
                    },
                    itemBuilder: (_) => const [
                      PopupMenuItem(value: 'delete', child: Row(children: [Icon(Icons.delete_outline_rounded, color: AppTheme.danger, size: 20), SizedBox(width: 10), Text('Delete enquiry')])),
                    ],
                  ),
              ],
              flexibleSpace: FlexibleSpaceBar(
                collapseMode: CollapseMode.pin,
                background: _Hero(enquiry: e),
              ),
            ),
            SliverPadding(
              padding: const EdgeInsets.fromLTRB(16, 14, 16, 110),
              sliver: SliverList.list(children: [
                // Quick actions
                FadeInUp(
                  child: Row(children: [
                    _QuickAction(icon: Icons.call_rounded, label: 'Call', color: AppTheme.info, onTap: () => _contact(e.callLink, 'call')),
                    const SizedBox(width: 10),
                    _QuickAction(icon: Icons.chat_rounded, label: 'WhatsApp', color: const Color(0xFF25D366), onTap: () => _contact(e.whatsappLink, 'whatsapp')),
                    const SizedBox(width: 10),
                    _QuickAction(icon: Icons.person_pin_circle_rounded, label: e.assigneeName == null ? 'Assign' : 'Owner', color: const Color(0xFF8B5CF6), onTap: canEdit ? _assign : null),
                    const SizedBox(width: 10),
                    _QuickAction(icon: Icons.swap_horiz_rounded, label: 'Status', color: AppTheme.warning, onTap: canEdit && !e.isConverted ? _changeStatus : null),
                  ]),
                ),
                const SizedBox(height: 14),

                // Follow-up banner
                if (e.isOpen)
                  FadeInUp(
                    delayMs: 40,
                    child: _FollowupBanner(enquiry: e, onLog: canEdit ? _logFollowup : null),
                  ),
                if (e.isConverted)
                  FadeInUp(delayMs: 40, child: _ConvertedBanner(enquiry: e)),
                if (e.isLost)
                  FadeInUp(
                    delayMs: 40,
                    child: _StatusBanner(
                      color: AppTheme.danger,
                      icon: Icons.cancel_rounded,
                      title: 'Marked lost',
                      subtitle: e.lostReason != null ? (EnquiryCatalog.lostReasons[e.lostReason!] ?? e.lostReason!) : 'No reason recorded',
                      actionLabel: canEdit ? 'Reopen' : null,
                      onAction: canEdit ? () => _run(() => ref.read(enquiriesProvider.notifier).setStatus(e.id, {'status': 'follow_up'}), success: 'Enquiry reopened') : null,
                    ),
                  ),
                const SizedBox(height: 14),

                // Details
                FadeInUp(
                  delayMs: 80,
                  child: SurfaceCard(
                    child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                      const FormSectionTitle('Details', icon: Icons.info_outline_rounded),
                      InfoRow(icon: Icons.phone_rounded, label: 'Phone', value: '+91 ${e.phone}', onTap: () => _contact(e.callLink, 'call')),
                      if (e.email != null) InfoRow(icon: Icons.alternate_email_rounded, label: 'Email', value: e.email!),
                      InfoRow(icon: EnquiryCatalog.sourceIcon(e.source ?? ''), label: 'Source', value: e.sourceLabel + (e.referredBy != null ? ' · ${e.referredBy}' : '')),
                      InfoRow(icon: Icons.card_membership_rounded, label: 'Interested in', value: e.interestedPlanTitle != null ? '${e.interestedPlanTitle}${e.interestedPlanAmount != null ? ' · ${EnquiryFmt.money(e.interestedPlanAmount)}' : ''}' : 'Not decided'),
                      if (e.budget != null) InfoRow(icon: Icons.currency_rupee_rounded, label: 'Budget', value: EnquiryFmt.money(e.budget)),
                      if (e.goal != null) InfoRow(icon: Icons.flag_rounded, label: 'Goal', value: e.goal!),
                      if (e.expectedJoinDate != null) InfoRow(icon: Icons.event_available_rounded, label: 'Expected join', value: EnquiryFmt.date(e.expectedJoinDate)),
                      if (e.preferredTime != null) InfoRow(icon: Icons.schedule_rounded, label: 'Preferred', value: e.preferredTime!),
                      if (e.gender != null || e.age != null)
                        InfoRow(icon: Icons.person_outline_rounded, label: 'Profile', value: [if (e.gender != null) e.gender![0].toUpperCase() + e.gender!.substring(1), if (e.age != null) '${e.age} yrs'].join(' · ')),
                      if (e.address != null) InfoRow(icon: Icons.location_on_outlined, label: 'Address', value: e.address!),
                      if (e.status == 'trial' && (e.trialStart != null || e.trialEnd != null))
                        InfoRow(icon: Icons.fitness_center_rounded, label: 'Trial', value: '${EnquiryFmt.date(e.trialStart)} → ${EnquiryFmt.date(e.trialEnd)}', valueColor: const Color(0xFF8B5CF6)),
                      InfoRow(icon: Icons.person_pin_circle_rounded, label: 'Assigned to', value: e.assigneeName ?? 'Unassigned', onTap: canEdit ? _assign : null),
                      InfoRow(icon: Icons.history_rounded, label: 'Created', value: '${EnquiryFmt.date(e.createdAt)} · ${e.daysInPipeline} ${e.daysInPipeline == 1 ? 'day' : 'days'} in pipeline'),
                      if (e.notes != null) ...[
                        const SizedBox(height: 8),
                        Container(
                          width: double.infinity,
                          padding: const EdgeInsets.all(12),
                          decoration: BoxDecoration(color: t.surfaceAlt, borderRadius: BorderRadius.circular(12)),
                          child: Text(e.notes!, style: context.typo.bodyMedium?.copyWith(height: 1.45)),
                        ),
                      ],
                    ]),
                  ),
                ),
                const SizedBox(height: 14),

                // Timeline
                FadeInUp(
                  delayMs: 120,
                  child: SurfaceCard(
                    child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                      Row(children: [
                        const Expanded(child: FormSectionTitle('Activity', icon: Icons.timeline_rounded)),
                        Padding(
                          padding: const EdgeInsets.only(bottom: 12),
                          child: StatusBadge('${e.followups.length} ${e.followups.length == 1 ? 'entry' : 'entries'}', color: AppTheme.info),
                        ),
                      ]),
                      if (e.followups.isEmpty)
                        Padding(
                          padding: const EdgeInsets.symmetric(vertical: 14),
                          child: Center(
                            child: Column(children: [
                              Icon(Icons.forum_outlined, size: 38, color: t.textTertiary),
                              const SizedBox(height: 8),
                              Text('No follow-ups yet', style: context.typo.titleSmall?.copyWith(color: t.textSecondary)),
                              Text('Log your first call or visit below.', style: context.typo.bodySmall?.copyWith(color: t.textTertiary)),
                            ]),
                          ),
                        )
                      else
                        _Timeline(followups: e.followups),
                    ]),
                  ),
                ),
              ]),
            ),
          ],
        ),
      ),
      bottomNavigationBar: e.isOpen && (canEdit || canConvert)
          ? SafeArea(
              minimum: const EdgeInsets.fromLTRB(16, 8, 16, 12),
              child: Row(children: [
                if (canEdit)
                  Expanded(
                    child: SizedBox(
                      height: 52,
                      child: OutlinedButton.icon(
                        onPressed: _busy ? null : _logFollowup,
                        style: OutlinedButton.styleFrom(
                          foregroundColor: AppTheme.brand,
                          side: const BorderSide(color: AppTheme.brand, width: 1.4),
                          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16)),
                        ),
                        icon: const Icon(Icons.add_comment_rounded, size: 20),
                        label: const Text('Log follow-up', style: TextStyle(fontWeight: FontWeight.w700)),
                      ),
                    ),
                  ),
                if (canEdit && canConvert) const SizedBox(width: 10),
                if (canConvert)
                  Expanded(
                    child: FireButton(
                      label: 'Convert',
                      icon: Icons.verified_rounded,
                      loading: _busy,
                      onPressed: _busy ? null : _convert,
                    ),
                  ),
              ]),
            )
          : null,
    );
  }
}

// ═══════════════════════════════════════════════════════════════════════════
//  Hero header
// ═══════════════════════════════════════════════════════════════════════════
class _Hero extends StatelessWidget {
  final Enquiry enquiry;
  const _Hero({required this.enquiry});

  @override
  Widget build(BuildContext context) {
    final e = enquiry;
    final c = e.statusColor;
    return Container(
      decoration: BoxDecoration(
        gradient: LinearGradient(
          begin: Alignment.topLeft,
          end: Alignment.bottomRight,
          colors: e.isConverted
              ? [AppTheme.success, const Color(0xFF059669)]
              : e.isLost
                  ? [const Color(0xFF64748B), const Color(0xFF334155)]
                  : [AppTheme.brand, AppTheme.brandDeep],
        ),
      ),
      child: SafeArea(
        bottom: false,
        child: Padding(
          padding: const EdgeInsets.fromLTRB(20, 44, 20, 10),
          child: Row(crossAxisAlignment: CrossAxisAlignment.center, children: [
            Container(
              padding: const EdgeInsets.all(3),
              decoration: BoxDecoration(borderRadius: BorderRadius.circular(24), border: Border.all(color: Colors.white.withOpacity(0.6), width: 2)),
              child: GxAvatar(name: e.name, size: 64, seed: e.id),
            ),
            const SizedBox(width: 16),
            Expanded(
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, mainAxisSize: MainAxisSize.min, children: [
                Text(e.name, maxLines: 2, overflow: TextOverflow.ellipsis, style: GoogleFonts.spaceGrotesk(fontSize: 22, fontWeight: FontWeight.w800, color: Colors.white, height: 1.1)),
                const SizedBox(height: 6),
                Text('+91 ${e.phone}', style: GoogleFonts.poppins(fontSize: 13, fontWeight: FontWeight.w500, color: Colors.white.withOpacity(0.9))),
                const SizedBox(height: 10),
                Wrap(spacing: 6, runSpacing: 6, children: [
                  _heroChip(EnquiryCatalog.statusIcon(e.status), e.statusLabel, e.isConverted || e.isLost ? Colors.white : c),
                  _heroChip(EnquiryCatalog.priorityIcon(e.priority), e.priorityLabel, Colors.white),
                  _heroChip(EnquiryCatalog.sourceIcon(e.source ?? ''), e.sourceLabel, Colors.white),
                ]),
              ]),
            ),
          ]),
        ),
      ),
    );
  }

  Widget _heroChip(IconData icon, String text, Color fg) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 4),
      decoration: BoxDecoration(color: Colors.white.withOpacity(0.18), borderRadius: BorderRadius.circular(20), border: Border.all(color: Colors.white.withOpacity(0.35))),
      child: Row(mainAxisSize: MainAxisSize.min, children: [
        Icon(icon, size: 12, color: Colors.white),
        const SizedBox(width: 4),
        Text(text, style: GoogleFonts.poppins(fontSize: 11, fontWeight: FontWeight.w700, color: Colors.white)),
      ]),
    );
  }
}

class _QuickAction extends StatelessWidget {
  final IconData icon;
  final String label;
  final Color color;
  final VoidCallback? onTap;
  const _QuickAction({required this.icon, required this.label, required this.color, this.onTap});

  @override
  Widget build(BuildContext context) {
    final t = context.tokens;
    final disabled = onTap == null;
    return Expanded(
      child: Opacity(
        opacity: disabled ? 0.45 : 1,
        child: Pressable(
          radius: 18,
          onTap: () {
            if (onTap == null) return;
            HapticFeedback.selectionClick();
            onTap!();
          },
          child: Container(
            padding: const EdgeInsets.symmetric(vertical: 12),
            decoration: BoxDecoration(color: t.surface, borderRadius: BorderRadius.circular(18), border: Border.all(color: t.border), boxShadow: context.subtleShadow),
            child: Column(children: [
              Container(
                width: 40, height: 40,
                decoration: BoxDecoration(color: color.withOpacity(0.14), borderRadius: BorderRadius.circular(13)),
                child: Icon(icon, color: color, size: 20),
              ),
              const SizedBox(height: 7),
              Text(label, maxLines: 1, overflow: TextOverflow.ellipsis, style: context.typo.labelMedium?.copyWith(fontWeight: FontWeight.w700, color: t.textSecondary, fontSize: 11.5)),
            ]),
          ),
        ),
      ),
    );
  }
}

class _FollowupBanner extends StatelessWidget {
  final Enquiry enquiry;
  final VoidCallback? onLog;
  const _FollowupBanner({required this.enquiry, this.onLog});

  @override
  Widget build(BuildContext context) {
    final e = enquiry;
    final t = context.tokens;
    final color = e.isOverdue ? AppTheme.danger : (e.isDueToday ? AppTheme.warning : (e.nextFollowUpAt == null ? t.textTertiary : AppTheme.info));
    final title = e.nextFollowUpAt == null
        ? 'No follow-up scheduled'
        : e.isOverdue
            ? 'Follow-up overdue'
            : e.isDueToday
                ? 'Follow-up due today'
                : 'Next follow-up';
    return Container(
      padding: const EdgeInsets.fromLTRB(14, 12, 12, 12),
      decoration: BoxDecoration(
        color: color.withOpacity(context.isDark ? 0.16 : 0.10),
        borderRadius: BorderRadius.circular(18),
        border: Border.all(color: color.withOpacity(0.35)),
      ),
      child: Row(children: [
        Container(
          width: 42, height: 42,
          decoration: BoxDecoration(color: color.withOpacity(0.18), borderRadius: BorderRadius.circular(13)),
          child: Icon(e.nextFollowUpAt == null ? Icons.event_busy_rounded : Icons.notifications_active_rounded, color: color, size: 22),
        ),
        const SizedBox(width: 12),
        Expanded(
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text(title, style: context.typo.titleSmall?.copyWith(fontWeight: FontWeight.w700, color: color)),
            const SizedBox(height: 2),
            if (e.nextFollowUpAt != null)
              Text('${EnquiryFmt.relativeDay(e.nextFollowUpAt!)} · ${EnquiryFmt.dateTime(e.nextFollowUpAt)}', style: context.typo.bodySmall?.copyWith(color: t.textSecondary, fontWeight: FontWeight.w600))
            else
              Text('${e.followupCount} follow-ups so far${e.lastContactedAt != null ? ' · last ${EnquiryFmt.timeAgo(e.lastContactedAt)}' : ''}', style: context.typo.bodySmall?.copyWith(color: t.textSecondary)),
          ]),
        ),
        if (onLog != null)
          FilledButton.tonal(
            onPressed: onLog,
            style: FilledButton.styleFrom(backgroundColor: color, foregroundColor: Colors.white, padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10), shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12))),
            child: const Text('Log', style: TextStyle(fontWeight: FontWeight.w700)),
          ),
      ]),
    );
  }
}

class _ConvertedBanner extends StatelessWidget {
  final Enquiry enquiry;
  const _ConvertedBanner({required this.enquiry});

  @override
  Widget build(BuildContext context) {
    final e = enquiry;
    return _StatusBanner(
      color: AppTheme.success,
      icon: Icons.verified_rounded,
      title: 'Converted to member 🎉',
      subtitle: '${e.convertedMemberName ?? 'Member'}${e.convertedMemberId != null ? ' · #${e.convertedMemberId}' : ''}${e.convertedAt != null ? ' · ${EnquiryFmt.date(e.convertedAt)}' : ''}',
    );
  }
}

class _StatusBanner extends StatelessWidget {
  final Color color;
  final IconData icon;
  final String title;
  final String subtitle;
  final String? actionLabel;
  final VoidCallback? onAction;
  const _StatusBanner({required this.color, required this.icon, required this.title, required this.subtitle, this.actionLabel, this.onAction});

  @override
  Widget build(BuildContext context) {
    final t = context.tokens;
    return Container(
      padding: const EdgeInsets.fromLTRB(14, 12, 12, 12),
      decoration: BoxDecoration(color: color.withOpacity(context.isDark ? 0.16 : 0.10), borderRadius: BorderRadius.circular(18), border: Border.all(color: color.withOpacity(0.35))),
      child: Row(children: [
        Container(width: 42, height: 42, decoration: BoxDecoration(color: color.withOpacity(0.18), borderRadius: BorderRadius.circular(13)), child: Icon(icon, color: color, size: 22)),
        const SizedBox(width: 12),
        Expanded(
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text(title, style: context.typo.titleSmall?.copyWith(fontWeight: FontWeight.w700, color: color)),
            const SizedBox(height: 2),
            Text(subtitle, style: context.typo.bodySmall?.copyWith(color: t.textSecondary, fontWeight: FontWeight.w600)),
          ]),
        ),
        if (actionLabel != null && onAction != null)
          TextButton(onPressed: onAction, style: TextButton.styleFrom(foregroundColor: color), child: Text(actionLabel!, style: const TextStyle(fontWeight: FontWeight.w700))),
      ]),
    );
  }
}

// ═══════════════════════════════════════════════════════════════════════════
//  Timeline
// ═══════════════════════════════════════════════════════════════════════════
class _Timeline extends StatelessWidget {
  final List<EnquiryFollowup> followups;
  const _Timeline({required this.followups});

  @override
  Widget build(BuildContext context) {
    final t = context.tokens;
    // Server returns newest first; keep it that way.
    return Column(children: [
      for (var i = 0; i < followups.length; i++)
        IntrinsicHeight(
          child: Row(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
            SizedBox(
              width: 36,
              child: Column(children: [
                Container(
                  width: 30, height: 30,
                  decoration: BoxDecoration(
                    color: _color(followups[i]).withOpacity(0.14),
                    shape: BoxShape.circle,
                    border: Border.all(color: _color(followups[i]).withOpacity(0.5)),
                  ),
                  child: Icon(EnquiryCatalog.followupTypeIcon(followups[i].type), size: 14, color: _color(followups[i])),
                ),
                if (i != followups.length - 1) Expanded(child: Container(width: 2, margin: const EdgeInsets.symmetric(vertical: 4), color: t.border)),
              ]),
            ),
            const SizedBox(width: 10),
            Expanded(
              child: Padding(
                padding: EdgeInsets.only(bottom: i == followups.length - 1 ? 0 : 16),
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  Row(children: [
                    Expanded(child: Text(followups[i].typeLabel + (followups[i].outcomeLabel != null ? ' · ${followups[i].outcomeLabel}' : ''), style: context.typo.titleSmall?.copyWith(fontWeight: FontWeight.w700))),
                    Text(EnquiryFmt.timeAgo(followups[i].createdAt), style: context.typo.bodySmall?.copyWith(color: t.textTertiary)),
                  ]),
                  if (followups[i].remark != null) ...[
                    const SizedBox(height: 3),
                    Text(followups[i].remark!, style: context.typo.bodyMedium?.copyWith(color: t.textSecondary, height: 1.4)),
                  ],
                  const SizedBox(height: 6),
                  Wrap(spacing: 6, runSpacing: 6, children: [
                    if (followups[i].statusAfter != null)
                      StatusBadge('→ ${EnquiryCatalog.statuses[followups[i].statusAfter!] ?? followups[i].statusAfter!}', color: EnquiryCatalog.statusColor(followups[i].statusAfter!)),
                    if (followups[i].nextFollowUpAt != null)
                      StatusBadge('Next: ${EnquiryFmt.dateTime(followups[i].nextFollowUpAt)}', color: AppTheme.info, icon: Icons.event_rounded),
                    if (followups[i].creatorName != null)
                      Padding(
                        padding: const EdgeInsets.only(top: 3),
                        child: Text('by ${followups[i].creatorName}', style: context.typo.bodySmall?.copyWith(color: t.textTertiary, fontSize: 11)),
                      ),
                  ]),
                ]),
              ),
            ),
          ]),
        ),
    ]);
  }

  Color _color(EnquiryFollowup f) {
    switch (f.outcome) {
      case 'interested':
      case 'visited':
      case 'trial_booked':
        return AppTheme.success;
      case 'not_reachable':
      case 'not_interested':
        return AppTheme.danger;
      case 'negotiating':
      case 'call_back':
        return AppTheme.warning;
      default:
        return f.type == 'whatsapp' ? const Color(0xFF25D366) : AppTheme.info;
    }
  }
}

// ═══════════════════════════════════════════════════════════════════════════
//  Status sheet
// ═══════════════════════════════════════════════════════════════════════════
class _StatusSheet extends StatefulWidget {
  final Enquiry enquiry;
  final EnquiryMeta meta;
  const _StatusSheet({required this.enquiry, required this.meta});

  @override
  State<_StatusSheet> createState() => _StatusSheetState();
}

class _StatusSheetState extends State<_StatusSheet> {
  late String status = widget.enquiry.status;
  String? lostReason;
  DateTime? trialStart;
  DateTime? trialEnd;

  @override
  void initState() {
    super.initState();
    lostReason = widget.enquiry.lostReason;
    trialStart = widget.enquiry.trialStart ?? DateTime.now();
    trialEnd = widget.enquiry.trialEnd ?? DateTime.now().add(const Duration(days: 3));
  }

  Future<void> _pick(bool start) async {
    final now = DateTime.now();
    final d = await showDatePicker(context: context, initialDate: (start ? trialStart : trialEnd) ?? now, firstDate: DateTime(now.year - 1), lastDate: DateTime(now.year + 1));
    if (d == null) return;
    setState(() {
      if (start) {
        trialStart = d;
        if (trialEnd != null && trialEnd!.isBefore(d)) trialEnd = d.add(const Duration(days: 3));
      } else {
        trialEnd = d;
      }
    });
  }

  @override
  Widget build(BuildContext context) {
    final t = context.tokens;
    final items = {for (final e in widget.meta.statuses.entries) if (e.key != 'converted') e.key: e.value};
    return SingleChildScrollView(
      padding: const EdgeInsets.fromLTRB(20, 8, 20, 20),
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, mainAxisSize: MainAxisSize.min, children: [
        Text('Change status', style: context.typo.titleLarge),
        Text('Use “Convert to member” to mark as converted.', style: context.typo.bodySmall?.copyWith(color: t.textTertiary)),
        const SizedBox(height: 14),
        for (final e in items.entries)
          Padding(
            padding: const EdgeInsets.only(bottom: 8),
            child: Material(
              color: status == e.key ? EnquiryCatalog.statusColor(e.key).withOpacity(0.12) : t.surfaceAlt,
              borderRadius: BorderRadius.circular(14),
              child: InkWell(
                borderRadius: BorderRadius.circular(14),
                onTap: () => setState(() => status = e.key),
                child: Container(
                  padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
                  decoration: BoxDecoration(borderRadius: BorderRadius.circular(14), border: Border.all(color: status == e.key ? EnquiryCatalog.statusColor(e.key) : t.border)),
                  child: Row(children: [
                    Icon(EnquiryCatalog.statusIcon(e.key), size: 20, color: EnquiryCatalog.statusColor(e.key)),
                    const SizedBox(width: 12),
                    Expanded(child: Text(e.value, style: context.typo.titleSmall?.copyWith(fontWeight: FontWeight.w700))),
                    if (status == e.key) Icon(Icons.check_circle_rounded, color: EnquiryCatalog.statusColor(e.key), size: 20),
                  ]),
                ),
              ),
            ),
          ),
        if (status == 'lost') ...[
          const SizedBox(height: 6),
          Text('WHY LOST?', style: context.typo.labelSmall?.copyWith(letterSpacing: 1.1)),
          const SizedBox(height: 8),
          ChipSelector<String>(items: widget.meta.lostReasons, value: lostReason, colorOf: (_) => AppTheme.danger, onChanged: (v) => setState(() => lostReason = v)),
        ],
        if (status == 'trial') ...[
          const SizedBox(height: 6),
          Row(children: [
            Expanded(child: PickerField(label: 'Trial start', icon: Icons.play_circle_outline_rounded, value: EnquiryFmt.date(trialStart), onTap: () => _pick(true))),
            const SizedBox(width: 10),
            Expanded(child: PickerField(label: 'Trial end', icon: Icons.stop_circle_outlined, value: EnquiryFmt.date(trialEnd), onTap: () => _pick(false))),
          ]),
        ],
        const SizedBox(height: 18),
        FireButton(
          label: 'Update status',
          icon: Icons.check_rounded,
          onPressed: status == widget.enquiry.status && status != 'trial' && status != 'lost'
              ? null
              : () {
                  if (status == 'lost' && lostReason == null) {
                    Toast.warning(context, 'Select a reason');
                    return;
                  }
                  Navigator.pop<Map<String, dynamic>>(context, {
                    'status': status,
                    if (status == 'lost') 'lost_reason': lostReason,
                    if (status == 'trial' && trialStart != null) 'trial_start': EnquiryFmt.ymd(trialStart!),
                    if (status == 'trial' && trialEnd != null) 'trial_end': EnquiryFmt.ymd(trialEnd!),
                  });
                },
        ),
      ]),
    );
  }
}

// ═══════════════════════════════════════════════════════════════════════════
//  Assign sheet
// ═══════════════════════════════════════════════════════════════════════════
class _AssignResult {
  final int? userId;
  const _AssignResult(this.userId);
}

class _AssignSheet extends StatelessWidget {
  final Enquiry enquiry;
  final EnquiryMeta meta;
  const _AssignSheet({required this.enquiry, required this.meta});

  @override
  Widget build(BuildContext context) {
    final t = context.tokens;
    final current = enquiry.assignedTo;
    Widget row({required String name, String? sub, int? id, IconData? icon}) {
      final selected = id == current;
      return ListTile(
        contentPadding: const EdgeInsets.symmetric(horizontal: 6),
        leading: icon != null
            ? Container(width: 42, height: 42, decoration: BoxDecoration(color: t.surfaceAlt, borderRadius: BorderRadius.circular(14)), child: Icon(icon, color: t.textTertiary))
            : GxAvatar(name: name, size: 42, seed: id),
        title: Text(name, style: context.typo.titleSmall?.copyWith(fontWeight: FontWeight.w700)),
        subtitle: sub != null ? Text(sub, style: context.typo.bodySmall?.copyWith(color: t.textTertiary)) : null,
        trailing: selected ? const Icon(Icons.check_circle_rounded, color: AppTheme.brand) : null,
        onTap: () => Navigator.pop(context, _AssignResult(id)),
      );
    }

    return SingleChildScrollView(
      padding: const EdgeInsets.fromLTRB(20, 8, 20, 20),
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, mainAxisSize: MainAxisSize.min, children: [
        Text('Assign owner', style: context.typo.titleLarge),
        Text('The owner gets a daily reminder for due follow-ups.', style: context.typo.bodySmall?.copyWith(color: t.textTertiary)),
        const SizedBox(height: 10),
        row(name: 'Unassigned', sub: 'Anyone can follow up', id: null, icon: Icons.person_off_outlined),
        const Divider(height: 8),
        for (final s in meta.staff)
          row(
            name: (s['name'] ?? '').toString(),
            sub: s['type']?.toString(),
            id: int.tryParse(s['id'].toString()),
          ),
      ]),
    );
  }
}
