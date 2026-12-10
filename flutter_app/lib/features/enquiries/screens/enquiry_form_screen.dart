import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:gymxbook/core/widgets/ui.dart';
import 'package:gymxbook/features/enquiries/models/enquiry.dart';
import 'package:gymxbook/features/enquiries/providers/enquiries_provider.dart';
import 'package:gymxbook/features/enquiries/widgets/enquiry_widgets.dart';

/// Add / edit an enquiry. Pops with the saved [Enquiry].
class EnquiryFormScreen extends ConsumerStatefulWidget {
  final Enquiry? existing;
  const EnquiryFormScreen({super.key, this.existing});

  bool get isEdit => existing != null;

  @override
  ConsumerState<EnquiryFormScreen> createState() => _EnquiryFormScreenState();
}

class _EnquiryFormScreenState extends ConsumerState<EnquiryFormScreen> {
  final _formKey = GlobalKey<FormState>();
  final nameCtrl = TextEditingController();
  final phoneCtrl = TextEditingController();
  final emailCtrl = TextEditingController();
  final ageCtrl = TextEditingController();
  final addressCtrl = TextEditingController();
  final referredCtrl = TextEditingController();
  final goalCtrl = TextEditingController();
  final budgetCtrl = TextEditingController();
  final notesCtrl = TextEditingController();

  String? gender;
  String source = 'walk_in';
  String priority = 'warm';
  String? preferredTime;
  int? planId;
  int? assignedTo;
  DateTime? expectedJoin;
  DateTime? nextFollowUp;
  bool submitting = false;
  bool showMore = false;

  static const preferredTimes = ['Morning', 'Afternoon', 'Evening', 'Night', 'Flexible'];

  @override
  void initState() {
    super.initState();
    final e = widget.existing;
    if (e != null) {
      nameCtrl.text = e.name;
      phoneCtrl.text = e.phone;
      emailCtrl.text = e.email ?? '';
      ageCtrl.text = e.age?.toString() ?? '';
      addressCtrl.text = e.address ?? '';
      referredCtrl.text = e.referredBy ?? '';
      goalCtrl.text = e.goal ?? '';
      budgetCtrl.text = e.budget != null ? e.budget!.toStringAsFixed(0) : '';
      notesCtrl.text = e.notes ?? '';
      gender = e.gender;
      source = e.source ?? 'walk_in';
      priority = e.priority;
      preferredTime = e.preferredTime;
      planId = e.interestedPlanId;
      assignedTo = e.assignedTo;
      expectedJoin = e.expectedJoinDate;
      nextFollowUp = e.nextFollowUpAt;
      showMore = e.notes != null || e.goal != null || e.budget != null || e.address != null || e.age != null;
    } else {
      // Default: follow up tomorrow at 11:00 — never let a fresh lead go cold.
      final tomorrow = DateTime.now().add(const Duration(days: 1));
      nextFollowUp = DateTime(tomorrow.year, tomorrow.month, tomorrow.day, 11);
    }
  }

  @override
  void dispose() {
    for (final c in [nameCtrl, phoneCtrl, emailCtrl, ageCtrl, addressCtrl, referredCtrl, goalCtrl, budgetCtrl, notesCtrl]) {
      c.dispose();
    }
    super.dispose();
  }

  Future<void> _pickDate({required DateTime? current, required ValueChanged<DateTime?> onPicked, bool withTime = false, DateTime? first}) async {
    final now = DateTime.now();
    final d = await showDatePicker(
      context: context,
      initialDate: current ?? now,
      firstDate: first ?? DateTime(now.year - 1),
      lastDate: DateTime(now.year + 2),
    );
    if (d == null || !mounted) return;
    if (!withTime) {
      onPicked(d);
      return;
    }
    final tm = await showTimePicker(context: context, initialTime: TimeOfDay.fromDateTime(current ?? DateTime(now.year, now.month, now.day, 11)));
    onPicked(DateTime(d.year, d.month, d.day, tm?.hour ?? 11, tm?.minute ?? 0));
  }

  Map<String, dynamic> _payload() {
    String? s(TextEditingController c) => c.text.trim().isEmpty ? null : c.text.trim();
    return {
      'name': nameCtrl.text.trim(),
      'phone': phoneCtrl.text.trim(),
      'email': s(emailCtrl),
      'gender': gender,
      'age': int.tryParse(ageCtrl.text.trim()),
      'address': s(addressCtrl),
      'source': source,
      'referred_by': source == 'referral' ? s(referredCtrl) : null,
      'interested_plan_id': planId,
      'goal': s(goalCtrl),
      'budget': double.tryParse(budgetCtrl.text.trim()),
      'expected_join_date': expectedJoin != null ? EnquiryFmt.ymd(expectedJoin!) : null,
      'preferred_time': preferredTime,
      'priority': priority,
      'next_follow_up_at': nextFollowUp != null ? EnquiryFmt.ymdHm(nextFollowUp!) : null,
      'assigned_to': assignedTo,
      'notes': s(notesCtrl),
    };
  }

  Future<void> _submit() async {
    FocusScope.of(context).unfocus();
    if (!(_formKey.currentState?.validate() ?? false)) return;
    setState(() => submitting = true);
    try {
      final n = ref.read(enquiriesProvider.notifier);
      final saved = widget.isEdit ? await n.update(widget.existing!.id, _payload()) : await n.create(_payload());
      if (!mounted) return;
      HapticFeedback.mediumImpact();
      Toast.success(context, widget.isEdit ? 'Enquiry updated' : 'Enquiry added');
      Navigator.pop(context, saved);
    } catch (e) {
      if (mounted) Toast.error(context, enquiryErrorMessage(e));
    } finally {
      if (mounted) setState(() => submitting = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final metaAsync = ref.watch(enquiryMetaProvider);
    final meta = metaAsync.value ?? const EnquiryMeta();
    final t = context.tokens;

    return Scaffold(
      appBar: AppBar(title: Text(widget.isEdit ? 'Edit Enquiry' : 'New Enquiry')),
      body: Form(
        key: _formKey,
        child: ListView(
          padding: const EdgeInsets.fromLTRB(16, 12, 16, 120),
          physics: const BouncingScrollPhysics(),
          children: [
            // ── Contact ─────────────────────────────────────────────
            FadeInUp(
              child: SurfaceCard(
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  const FormSectionTitle('Contact', icon: Icons.person_rounded),
                  TextFormField(
                    controller: nameCtrl,
                    textCapitalization: TextCapitalization.words,
                    decoration: const InputDecoration(labelText: 'Full name *', prefixIcon: Icon(Icons.badge_outlined)),
                    validator: (v) => (v == null || v.trim().length < 2) ? 'Enter the name' : null,
                  ),
                  const SizedBox(height: 12),
                  TextFormField(
                    controller: phoneCtrl,
                    keyboardType: TextInputType.phone,
                    inputFormatters: [FilteringTextInputFormatter.digitsOnly, LengthLimitingTextInputFormatter(10)],
                    decoration: const InputDecoration(labelText: 'Phone *', prefixIcon: Icon(Icons.phone_rounded), prefixText: '+91 '),
                    validator: (v) {
                      final p = (v ?? '').trim();
                      if (p.length != 10 || !RegExp(r'^[6-9]').hasMatch(p)) return 'Enter valid 10 digit phone';
                      return null;
                    },
                  ),
                  const SizedBox(height: 12),
                  TextFormField(
                    controller: emailCtrl,
                    keyboardType: TextInputType.emailAddress,
                    decoration: const InputDecoration(labelText: 'Email (optional)', prefixIcon: Icon(Icons.alternate_email_rounded)),
                    validator: (v) {
                      final s = (v ?? '').trim();
                      if (s.isEmpty) return null;
                      return RegExp(r'^[^@\s]+@[^@\s]+\.[^@\s]+$').hasMatch(s) ? null : 'Invalid email';
                    },
                  ),
                  const SizedBox(height: 14),
                  Text('GENDER', style: context.typo.labelSmall?.copyWith(letterSpacing: 1.1)),
                  const SizedBox(height: 8),
                  ChipSelector<String>(
                    items: const {'male': 'Male', 'female': 'Female', 'other': 'Other'},
                    value: gender,
                    allowClear: true,
                    iconOf: (g) => g == 'male' ? Icons.male_rounded : (g == 'female' ? Icons.female_rounded : Icons.transgender_rounded),
                    onChanged: (v) => setState(() => gender = v),
                  ),
                ]),
              ),
            ),
            const SizedBox(height: 14),

            // ── Lead details ────────────────────────────────────────
            FadeInUp(
              delayMs: 60,
              child: SurfaceCard(
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  const FormSectionTitle('Lead details', icon: Icons.track_changes_rounded),
                  Text('PRIORITY', style: context.typo.labelSmall?.copyWith(letterSpacing: 1.1)),
                  const SizedBox(height: 8),
                  ChipSelector<String>(
                    items: meta.priorities,
                    value: priority,
                    colorOf: EnquiryCatalog.priorityColor,
                    iconOf: EnquiryCatalog.priorityIcon,
                    onChanged: (v) => setState(() => priority = v ?? 'warm'),
                  ),
                  const SizedBox(height: 16),
                  Text('SOURCE', style: context.typo.labelSmall?.copyWith(letterSpacing: 1.1)),
                  const SizedBox(height: 8),
                  ChipSelector<String>(
                    items: meta.sources,
                    value: source,
                    iconOf: EnquiryCatalog.sourceIcon,
                    onChanged: (v) => setState(() => source = v ?? 'walk_in'),
                  ),
                  if (source == 'referral') ...[
                    const SizedBox(height: 12),
                    TextFormField(
                      controller: referredCtrl,
                      textCapitalization: TextCapitalization.words,
                      decoration: const InputDecoration(labelText: 'Referred by', prefixIcon: Icon(Icons.group_add_rounded)),
                    ),
                  ],
                  const SizedBox(height: 16),
                  DropdownButtonFormField<int?>(
                    value: meta.plans.any((p) => p['id'] == planId || p['id'].toString() == planId?.toString()) ? planId : null,
                    isExpanded: true,
                    decoration: const InputDecoration(labelText: 'Interested plan', prefixIcon: Icon(Icons.card_membership_rounded)),
                    hint: Text(metaAsync.isLoading ? 'Loading plans…' : 'Not decided yet'),
                    items: [
                      const DropdownMenuItem<int?>(value: null, child: Text('Not decided yet')),
                      for (final p in meta.plans)
                        DropdownMenuItem<int?>(
                          value: int.tryParse(p['id'].toString()),
                          child: Text('${p['title']}  •  ${EnquiryFmt.money(double.tryParse(p['amount'].toString()))}', overflow: TextOverflow.ellipsis),
                        ),
                    ],
                    onChanged: (v) => setState(() => planId = v),
                  ),
                  const SizedBox(height: 12),
                  Row(children: [
                    Expanded(
                      child: PickerField(
                        label: 'Expected join',
                        icon: Icons.event_available_rounded,
                        value: expectedJoin != null ? EnquiryFmt.date(expectedJoin) : 'Select',
                        onTap: () => _pickDate(current: expectedJoin, onPicked: (d) => setState(() => expectedJoin = d)),
                        onClear: () => setState(() => expectedJoin = null),
                      ),
                    ),
                    const SizedBox(width: 10),
                    Expanded(
                      child: DropdownButtonFormField<String?>(
                        value: preferredTime != null && preferredTimes.contains(preferredTime) ? preferredTime : null,
                        decoration: const InputDecoration(labelText: 'Preferred time', prefixIcon: Icon(Icons.schedule_rounded)),
                        items: [
                          const DropdownMenuItem<String?>(value: null, child: Text('Any')),
                          for (final p in preferredTimes) DropdownMenuItem<String?>(value: p, child: Text(p)),
                        ],
                        onChanged: (v) => setState(() => preferredTime = v),
                      ),
                    ),
                  ]),
                ]),
              ),
            ),
            const SizedBox(height: 14),

            // ── Follow-up & owner ───────────────────────────────────
            FadeInUp(
              delayMs: 120,
              child: SurfaceCard(
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  const FormSectionTitle('Follow-up & owner', icon: Icons.event_repeat_rounded),
                  PickerField(
                    label: 'Next follow-up',
                    icon: Icons.notifications_active_rounded,
                    value: nextFollowUp != null ? '${EnquiryFmt.relativeDay(nextFollowUp!)} · ${EnquiryFmt.dateTime(nextFollowUp)}' : 'Select',
                    onTap: () => _pickDate(current: nextFollowUp, withTime: true, first: DateTime.now().subtract(const Duration(days: 1)), onPicked: (d) => setState(() => nextFollowUp = d)),
                    onClear: () => setState(() => nextFollowUp = null),
                  ),
                  const SizedBox(height: 8),
                  Wrap(spacing: 8, runSpacing: 8, children: [
                    for (final (label, days) in const [('Tomorrow', 1), ('In 3 days', 3), ('Next week', 7)])
                      ActionChip(
                        avatar: const Icon(Icons.bolt_rounded, size: 15),
                        label: Text(label),
                        onPressed: () {
                          final d = DateTime.now().add(Duration(days: days));
                          setState(() => nextFollowUp = DateTime(d.year, d.month, d.day, 11));
                        },
                      ),
                  ]),
                  if (meta.staff.isNotEmpty) ...[
                    const SizedBox(height: 14),
                    DropdownButtonFormField<int?>(
                      value: meta.staff.any((s) => s['id'].toString() == assignedTo?.toString()) ? assignedTo : null,
                      isExpanded: true,
                      decoration: const InputDecoration(labelText: 'Assign to', prefixIcon: Icon(Icons.person_pin_circle_rounded)),
                      items: [
                        const DropdownMenuItem<int?>(value: null, child: Text('Unassigned')),
                        for (final s in meta.staff)
                          DropdownMenuItem<int?>(
                            value: int.tryParse(s['id'].toString()),
                            child: Text('${s['name']}${s['type'] != null ? '  (${s['type']})' : ''}', overflow: TextOverflow.ellipsis),
                          ),
                      ],
                      onChanged: (v) => setState(() => assignedTo = v),
                    ),
                  ],
                ]),
              ),
            ),
            const SizedBox(height: 14),

            // ── More (collapsible) ──────────────────────────────────
            FadeInUp(
              delayMs: 180,
              child: SurfaceCard(
                padding: EdgeInsets.zero,
                child: Theme(
                  data: Theme.of(context).copyWith(dividerColor: Colors.transparent),
                  child: ExpansionTile(
                    initiallyExpanded: showMore,
                    onExpansionChanged: (v) => setState(() => showMore = v),
                    tilePadding: const EdgeInsets.symmetric(horizontal: 18, vertical: 4),
                    childrenPadding: const EdgeInsets.fromLTRB(18, 0, 18, 18),
                    leading: Container(
                      width: 30, height: 30,
                      decoration: BoxDecoration(color: AppTheme.info.withOpacity(0.12), borderRadius: BorderRadius.circular(9)),
                      child: const Icon(Icons.notes_rounded, size: 16, color: AppTheme.info),
                    ),
                    title: Text('More details', style: context.typo.titleMedium?.copyWith(fontWeight: FontWeight.w700)),
                    subtitle: Text('Goal, budget, age, address, notes', style: context.typo.bodySmall?.copyWith(color: t.textTertiary)),
                    children: [
                      TextFormField(
                        controller: goalCtrl,
                        textCapitalization: TextCapitalization.sentences,
                        decoration: const InputDecoration(labelText: 'Fitness goal', prefixIcon: Icon(Icons.flag_rounded), hintText: 'Weight loss, muscle gain…'),
                      ),
                      const SizedBox(height: 12),
                      Row(children: [
                        Expanded(
                          child: TextFormField(
                            controller: budgetCtrl,
                            keyboardType: TextInputType.number,
                            inputFormatters: [FilteringTextInputFormatter.digitsOnly],
                            decoration: const InputDecoration(labelText: 'Budget', prefixIcon: Icon(Icons.currency_rupee_rounded)),
                          ),
                        ),
                        const SizedBox(width: 10),
                        Expanded(
                          child: TextFormField(
                            controller: ageCtrl,
                            keyboardType: TextInputType.number,
                            inputFormatters: [FilteringTextInputFormatter.digitsOnly, LengthLimitingTextInputFormatter(3)],
                            decoration: const InputDecoration(labelText: 'Age', prefixIcon: Icon(Icons.cake_outlined)),
                            validator: (v) {
                              final s = (v ?? '').trim();
                              if (s.isEmpty) return null;
                              final a = int.tryParse(s) ?? 0;
                              return (a < 5 || a > 100) ? '5–100' : null;
                            },
                          ),
                        ),
                      ]),
                      const SizedBox(height: 12),
                      TextFormField(
                        controller: addressCtrl,
                        textCapitalization: TextCapitalization.words,
                        decoration: const InputDecoration(labelText: 'Address / area', prefixIcon: Icon(Icons.location_on_outlined)),
                      ),
                      const SizedBox(height: 12),
                      TextFormField(
                        controller: notesCtrl,
                        maxLines: 3,
                        textCapitalization: TextCapitalization.sentences,
                        decoration: const InputDecoration(labelText: 'Notes', alignLabelWithHint: true, prefixIcon: Padding(padding: EdgeInsets.only(bottom: 40), child: Icon(Icons.sticky_note_2_outlined))),
                      ),
                    ],
                  ),
                ),
              ),
            ),
          ],
        ),
      ),
      bottomNavigationBar: SafeArea(
        minimum: const EdgeInsets.fromLTRB(16, 8, 16, 12),
        child: FireButton(
          label: widget.isEdit ? 'Save changes' : 'Add Enquiry',
          icon: widget.isEdit ? Icons.save_rounded : Icons.person_add_alt_1_rounded,
          loading: submitting,
          onPressed: submitting ? null : _submit,
        ),
      ),
    );
  }
}
