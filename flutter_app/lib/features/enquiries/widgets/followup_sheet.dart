import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:gymxbook/core/widgets/ui.dart';
import 'package:gymxbook/features/enquiries/models/enquiry.dart';
import 'package:gymxbook/features/enquiries/providers/enquiries_provider.dart';
import 'package:gymxbook/features/enquiries/widgets/enquiry_widgets.dart';

/// Opens the "Log follow-up" bottom sheet and, when saved, posts it to the
/// server. Returns the updated [Enquiry] or null when dismissed.
///
/// [initialType] pre-selects how the lead was contacted (e.g. 'call' after
/// tapping the call icon, 'whatsapp' after WhatsApp). [prompt] is shown as a
/// small banner explaining why the sheet popped up (after-call flow).
Future<Enquiry?> showFollowupSheet(
  BuildContext context,
  WidgetRef ref,
  Enquiry enquiry, {
  String initialType = 'call',
  String? prompt,
}) async {
  final meta = await ref.read(enquiryMetaProvider.future);
  if (!context.mounted) return null;
  final data = await showAppSheet<Map<String, dynamic>>(
    context,
    maxHeightFactor: 0.92,
    child: FollowupSheet(enquiry: enquiry, meta: meta, initialType: initialType, prompt: prompt),
  );
  if (data == null || !context.mounted) return null;
  try {
    final updated = await ref.read(enquiriesProvider.notifier).addFollowup(enquiry.id, data);
    if (context.mounted) {
      HapticFeedback.mediumImpact();
      Toast.success(context, 'Follow-up logged');
    }
    return updated;
  } catch (e) {
    if (context.mounted) Toast.error(context, enquiryErrorMessage(e));
    return null;
  }
}

class FollowupSheet extends StatefulWidget {
  final Enquiry enquiry;
  final EnquiryMeta meta;
  final String initialType;
  final String? prompt;
  const FollowupSheet({super.key, required this.enquiry, required this.meta, this.initialType = 'call', this.prompt});

  @override
  State<FollowupSheet> createState() => _FollowupSheetState();
}

class _FollowupSheetState extends State<FollowupSheet> {
  late String type = widget.meta.followupTypes.containsKey(widget.initialType) ? widget.initialType : 'call';
  String? outcome;
  String? status;
  final remarkCtrl = TextEditingController();
  DateTime? next;
  bool noNext = false;

  @override
  void initState() {
    super.initState();
    final d = DateTime.now().add(const Duration(days: 2));
    next = DateTime(d.year, d.month, d.day, 11);
  }

  @override
  void dispose() {
    remarkCtrl.dispose();
    super.dispose();
  }

  // Suggest a sensible status from the outcome, but keep it editable.
  void _onOutcome(String? o) {
    setState(() {
      outcome = o;
      switch (o) {
        case 'trial_booked':
          status = 'trial';
          break;
        case 'negotiating':
          status = 'negotiation';
          break;
        case 'not_interested':
          status = 'lost';
          break;
        case 'interested':
        case 'call_back':
        case 'visited':
        case 'not_reachable':
          if (widget.enquiry.status == 'new') status = 'contacted';
          break;
        default:
          break;
      }
    });
  }

  Future<void> _pickNext() async {
    final now = DateTime.now();
    final d = await showDatePicker(context: context, initialDate: next ?? now, firstDate: now.subtract(const Duration(days: 1)), lastDate: DateTime(now.year + 2));
    if (d == null || !mounted) return;
    final tm = await showTimePicker(context: context, initialTime: TimeOfDay.fromDateTime(next ?? DateTime(now.year, now.month, now.day, 11)));
    setState(() {
      next = DateTime(d.year, d.month, d.day, tm?.hour ?? 11, tm?.minute ?? 0);
      noNext = false;
    });
  }

  void _save() {
    if (outcome == null && remarkCtrl.text.trim().isEmpty) {
      Toast.warning(context, 'Pick an outcome or write a remark');
      return;
    }
    Navigator.pop<Map<String, dynamic>>(context, {
      'type': type,
      'outcome': outcome,
      'remark': remarkCtrl.text.trim().isEmpty ? null : remarkCtrl.text.trim(),
      'next_follow_up_at': noNext || next == null ? null : EnquiryFmt.ymdHm(next!),
      'status': status,
      if (status == 'lost') 'lost_reason': outcome == 'not_interested' ? 'not_interested' : 'other',
    });
  }

  @override
  Widget build(BuildContext context) {
    final t = context.tokens;
    final openStatuses = {for (final e in widget.meta.statuses.entries) if (e.key != 'converted') e.key: e.value};
    return Column(mainAxisSize: MainAxisSize.min, children: [
      Flexible(
        child: SingleChildScrollView(
          padding: const EdgeInsets.fromLTRB(20, 8, 20, 8),
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, mainAxisSize: MainAxisSize.min, children: [
            Row(children: [
              Expanded(
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  Text('Log follow-up', style: context.typo.titleLarge),
                  Text(widget.enquiry.name, style: context.typo.bodySmall?.copyWith(color: t.textTertiary)),
                ]),
              ),
              TextButton(onPressed: () => Navigator.pop(context), child: const Text('Skip')),
            ]),
            if (widget.prompt != null) ...[
              const SizedBox(height: 10),
              Container(
                padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
                decoration: BoxDecoration(color: AppTheme.brand.withOpacity(0.10), borderRadius: BorderRadius.circular(12), border: Border.all(color: AppTheme.brand.withOpacity(0.3))),
                child: Row(children: [
                  const Icon(Icons.phone_callback_rounded, size: 18, color: AppTheme.brand),
                  const SizedBox(width: 8),
                  Expanded(child: Text(widget.prompt!, style: context.typo.bodySmall?.copyWith(color: AppTheme.brand, fontWeight: FontWeight.w600))),
                ]),
              ),
            ],
            const SizedBox(height: 16),
            Text('HOW DID YOU REACH OUT?', style: context.typo.labelSmall?.copyWith(letterSpacing: 1.1)),
            const SizedBox(height: 8),
            ChipSelector<String>(items: widget.meta.followupTypes, value: type, iconOf: EnquiryCatalog.followupTypeIcon, onChanged: (v) => setState(() => type = v ?? 'call')),
            const SizedBox(height: 16),
            Text('OUTCOME', style: context.typo.labelSmall?.copyWith(letterSpacing: 1.1)),
            const SizedBox(height: 8),
            ChipSelector<String>(items: widget.meta.followupOutcomes, value: outcome, allowClear: true, onChanged: _onOutcome),
            const SizedBox(height: 16),
            TextField(
              controller: remarkCtrl,
              maxLines: 3,
              textCapitalization: TextCapitalization.sentences,
              decoration: const InputDecoration(labelText: 'Remark', hintText: 'What did they say? Any objections?', alignLabelWithHint: true),
            ),
            const SizedBox(height: 14),
            Text('NEXT FOLLOW-UP', style: context.typo.labelSmall?.copyWith(letterSpacing: 1.1)),
            const SizedBox(height: 8),
            Wrap(spacing: 8, runSpacing: 8, children: [
              for (final (label, days) in const [('Tomorrow', 1), ('2 days', 2), ('1 week', 7)])
                FilterPill(
                  label: label,
                  selected: !noNext && next != null && _sameDay(next!, DateTime.now().add(Duration(days: days))),
                  onTap: () {
                    final d = DateTime.now().add(Duration(days: days));
                    setState(() {
                      next = DateTime(d.year, d.month, d.day, next?.hour ?? 11, next?.minute ?? 0);
                      noNext = false;
                    });
                  },
                ),
              FilterPill(label: 'Pick…', icon: Icons.calendar_month_rounded, selected: false, onTap: _pickNext),
              FilterPill(label: 'None', selected: noNext, color: t.textTertiary, onTap: () => setState(() => noNext = true)),
            ]),
            if (!noNext && next != null) ...[
              const SizedBox(height: 8),
              Row(children: [
                const Icon(Icons.notifications_active_rounded, size: 15, color: AppTheme.info),
                const SizedBox(width: 6),
                Text('${EnquiryFmt.relativeDay(next!)} · ${EnquiryFmt.dateTime(next)}', style: context.typo.bodySmall?.copyWith(color: AppTheme.info, fontWeight: FontWeight.w700)),
                TextButton(onPressed: _pickNext, child: const Text('Change time')),
              ]),
            ],
            const SizedBox(height: 10),
            DropdownButtonFormField<String?>(
              value: status,
              decoration: const InputDecoration(labelText: 'Move status to', prefixIcon: Icon(Icons.swap_horiz_rounded)),
              items: [
                const DropdownMenuItem<String?>(value: null, child: Text('Keep as is')),
                for (final e in openStatuses.entries)
                  DropdownMenuItem<String?>(
                    value: e.key,
                    child: Row(children: [
                      Icon(EnquiryCatalog.statusIcon(e.key), size: 16, color: EnquiryCatalog.statusColor(e.key)),
                      const SizedBox(width: 8),
                      Text(e.value),
                    ]),
                  ),
              ],
              onChanged: (v) => setState(() => status = v),
            ),
            const SizedBox(height: 8),
          ]),
        ),
      ),
      Container(
        padding: const EdgeInsets.fromLTRB(16, 10, 16, 12),
        decoration: BoxDecoration(border: Border(top: BorderSide(color: t.border))),
        child: FireButton(label: 'Save follow-up', icon: Icons.check_rounded, onPressed: _save),
      ),
    ]);
  }

  bool _sameDay(DateTime a, DateTime b) => a.year == b.year && a.month == b.month && a.day == b.day;
}
