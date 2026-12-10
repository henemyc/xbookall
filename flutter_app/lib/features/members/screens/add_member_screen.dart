import 'dart:io';
import 'dart:math' as math;
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:google_fonts/google_fonts.dart';
import 'package:image_picker/image_picker.dart';
import 'package:image_cropper/image_cropper.dart';
import 'package:gymxbook/core/widgets/ui.dart';
import 'package:gymxbook/core/api/api_client.dart';
import 'package:gymxbook/features/auth/providers/auth_provider.dart';
import 'package:gymxbook/features/memberships/plan_offer_utils.dart';
import 'package:gymxbook/features/members/screens/member_detail_screen.dart';

class _MemberPaymentRow {
  final TextEditingController amountCtrl;
  String method;

  _MemberPaymentRow({String amount = '', this.method = 'cash'}) : amountCtrl = TextEditingController(text: amount);

  double get amount => double.tryParse(amountCtrl.text.trim()) ?? 0;

  void dispose() => amountCtrl.dispose();
}

class AddMemberScreen extends ConsumerStatefulWidget {
  /// Optional prefill (from `GET /enquiries/{id}/convert`). Keys follow the
  /// POST /members payload: name, phone_number, email, gender, address,
  /// membership_plan, trainer_assign, fitness_goal, membership_start_date.
  final Map<String, dynamic>? prefill;

  /// When set, the enquiry is marked converted after the member is created.
  final int? enquiryId;

  const AddMemberScreen({super.key, this.prefill, this.enquiryId});
  @override
  ConsumerState<AddMemberScreen> createState() => _AddMemberScreenState();
}

class _AddMemberScreenState extends ConsumerState<AddMemberScreen> {
  final nameCtrl = TextEditingController();
  final emailCtrl = TextEditingController();
  final phoneCtrl = TextEditingController();
  final addressCtrl = TextEditingController();
  final cityCtrl = TextEditingController();
  final regFeeCtrl = TextEditingController();
  final discountCtrl = TextEditingController();
  final List<_MemberPaymentRow> paymentRows = [_MemberPaymentRow()];

  String? selectedPlan;
  String? selectedTrainer;
  String? selectedClass;
  String gender = 'male';
  String? selectedCategory;
  DateTime? startDate = DateTime.now();
  DateTime? expiryDate = DateTime.now().add(const Duration(days: 30));
  DateTime? dob;

  List plans = [];
  List trainers = [];
  List categories = [];
  List classes = [];
  bool loadingMeta = true;
  bool submitting = false;

  // Member documents (Aadhaar front/back) captured before submission.
  File? _aadhaarFront;
  File? _aadhaarBack;

  @override
  void initState() {
    super.initState();
    _applyPrefill();
    _loadMeta();
  }

  String? _fitnessGoalPrefill;

  void _applyPrefill() {
    final p = widget.prefill;
    if (p == null) return;
    String s(dynamic v) => v == null ? '' : v.toString();
    nameCtrl.text = s(p['name']);
    emailCtrl.text = s(p['email']);
    phoneCtrl.text = s(p['phone_number']).replaceAll(RegExp(r'\D'), '');
    if (phoneCtrl.text.length > 10) phoneCtrl.text = phoneCtrl.text.substring(phoneCtrl.text.length - 10);
    addressCtrl.text = s(p['address']);
    cityCtrl.text = s(p['city']);
    final g = s(p['gender']).toLowerCase();
    if (g == 'male' || g == 'female' || g == 'other') gender = g;
    final plan = int.tryParse(s(p['membership_plan']));
    if (plan != null && plan > 0) selectedPlan = plan.toString();
    final trainer = int.tryParse(s(p['trainer_assign']));
    if (trainer != null && trainer > 0) selectedTrainer = trainer.toString();
    final start = DateTime.tryParse(s(p['membership_start_date']));
    if (start != null) startDate = start;
    _fitnessGoalPrefill = s(p['fitness_goal']).isEmpty ? null : s(p['fitness_goal']);
  }

  // ---- Phone availability / Left-member rejoin (Task 44) ----
  bool _phoneChecking = false;
  String? _phoneTakenMessage;
  Map<String, dynamic>? _leftMatch;
  String _lastCheckedPhone = '';

  void _onPhoneChanged() {
    final phone = phoneCtrl.text.trim();
    if (phone.length != 10) {
      if (_phoneTakenMessage != null || _leftMatch != null) setState(() { _phoneTakenMessage = null; _leftMatch = null; });
      _lastCheckedPhone = '';
      return;
    }
    if (phone == _lastCheckedPhone) return;
    _lastCheckedPhone = phone;
    _checkPhone(phone);
  }

  Future<void> _checkPhone(String phone) async {
    setState(() { _phoneChecking = true; _phoneTakenMessage = null; _leftMatch = null; });
    try {
      final res = await ref.read(apiClientProvider).checkMemberPhone(phone);
      if (!mounted || phoneCtrl.text.trim() != phone) return;
      final available = res['available'] != false;
      final left = res['left_member'];
      setState(() {
        _phoneTakenMessage = available ? null : (res['message'] ?? 'This number is already registered').toString();
        _leftMatch = left is Map ? Map<String, dynamic>.from(left) : null;
      });
    } catch (_) {
      // Network hiccup: don't block the form; server validates again on submit.
    } finally {
      if (mounted) setState(() => _phoneChecking = false);
    }
  }

  Future<void> _rejoinLeftMember() async {
    final m = _leftMatch;
    if (m == null) return;
    final id = int.tryParse(m['id'].toString());
    if (id == null) return;
    try {
      final res = await ref.read(apiClientProvider).rejoinMember(id);
      if (!mounted) return;
      Toast.success(context, (res['message'] ?? 'Member rejoined — renew their plan to activate').toString());
      // Go straight to the member's page so the owner can Renew immediately.
      Navigator.pushReplacement(context, MaterialPageRoute(
        builder: (_) => MemberDetailScreen(memberId: id, memberName: (m['name'] ?? '').toString()),
      ));
    } catch (e) {
      if (mounted) Toast.error(context, 'Could not rejoin: $e');
    }
  }

  @override
  void dispose() {
    nameCtrl.dispose();
    emailCtrl.dispose();
    phoneCtrl.dispose();
    addressCtrl.dispose();
    cityCtrl.dispose();
    regFeeCtrl.dispose();
    discountCtrl.dispose();
    for (final row in paymentRows) {
      row.dispose();
    }
    super.dispose();
  }

  bool get _trainersAllowed {
    final user = ref.read(authProvider).user;
    final tier = user?['current_tier'];
    final tierCode = tier is Map ? (tier['code'] ?? '').toString().toLowerCase() : '';
    final features = user?['plan_features'];
    if (features is Map && features.containsKey('trainers_enabled')) {
      final value = features['trainers_enabled'];
      if (value is bool) return value;
      return !['0', 'false', 'no', 'disabled', 'coming_soon'].contains(value.toString().toLowerCase());
    }
    if (tierCode == 'bronze') return false;
    return true;
  }

  bool get _classesAllowed {
    final user = ref.read(authProvider).user;
    final tier = user?['current_tier'];
    final tierCode = tier is Map ? (tier['code'] ?? '').toString().toLowerCase() : '';
    final features = user?['plan_features'];
    if (features is Map && features.containsKey('classes_enabled')) {
      final value = features['classes_enabled'];
      if (value is bool) return value;
      return !['0', 'false', 'no', 'disabled', 'coming_soon'].contains(value.toString().toLowerCase());
    }
    if (tierCode == 'bronze') return false;
    return false;
  }

  List<DropdownMenuItem<String>> _planItems() {
    return plans.whereType<Map>().map((p) {
      return DropdownMenuItem<String>(
        value: p['id'].toString(),
        child: Text(PlanOfferUtils.pickerLabel(p), overflow: TextOverflow.ellipsis),
      );
    }).toList();
  }

  String? get _validSelectedPlan {
    if (selectedPlan == null) return null;
    return plans.any((p) => p is Map && p['id'].toString() == selectedPlan) ? selectedPlan : null;
  }

  List _extractList(Map<String, dynamic> res, String key, [String? altKey]) {
    final direct = res[key] ?? (altKey == null ? null : res[altKey]) ?? res['data'];
    if (direct is List) return direct;
    if (direct is Map) {
      final nested = direct[key] ?? (altKey == null ? null : direct[altKey]) ?? direct['data'] ?? direct['items'] ?? direct['rows'];
      if (nested is List) return nested;
    }
    return const [];
  }

  Future<void> _loadMeta() async {
    setState(() => loadingMeta = true);
    final api = ref.read(apiClientProvider);
    List loadedPlans = [];
    List loadedTrainers = [];
    List loadedCategories = [];
    List loadedClasses = [];

    try {
      final res = await api.getMemberships();
      loadedPlans = _extractList(res, 'memberships', 'plans');
    } catch (e) {
      // ignore: avoid_print
      print('AddMember plans error: $e');
    }

    if (_trainersAllowed) {
      try {
        final res = await api.getTrainers();
        loadedTrainers = _extractList(res, 'trainers');
      } catch (e) {
        // Trainer module can be locked by plan; do not block plans/classes.
        // ignore: avoid_print
        print('AddMember trainers skipped/error: $e');
      }
    }

    try {
      final res = await api.getCategories();
      loadedCategories = _extractList(res, 'categories');
    } catch (e) {
      // ignore: avoid_print
      print('AddMember categories error: $e');
    }

    if (_classesAllowed) {
      try {
        final res = await api.getClasses();
        loadedClasses = _extractList(res, 'classes');
      } catch (e) {
        // ignore: avoid_print
        print('AddMember classes skipped/error: $e');
      }
    }

    // Prefill City with the gym's city (Settings → Gym Profile) when the field
    // is still empty (never overrides an enquiry-convert prefill or user input).
    if (cityCtrl.text.trim().isEmpty) {
      try {
        final res = await api.getGymProfile();
        final profile = (res['profile'] is Map) ? Map<String, dynamic>.from(res['profile']) : res;
        final gymCity = (profile['company_city'] ?? '').toString().trim();
        if (gymCity.isNotEmpty && mounted && cityCtrl.text.trim().isEmpty) cityCtrl.text = gymCity;
      } catch (_) {
        // optional nicety — ignore failures
      }
    }

    if (!mounted) return;
    setState(() {
      plans = loadedPlans;
      trainers = loadedTrainers;
      categories = loadedCategories;
      classes = loadedClasses;
      if (!_trainersAllowed) selectedTrainer = null;
      if (!_classesAllowed) selectedClass = null;
      // Prefilled selections that no longer exist must not break the dropdowns.
      if (selectedTrainer != null && !trainers.any((t) => t is Map && t['id'].toString() == selectedTrainer)) selectedTrainer = null;
      if (selectedPlan != null && !plans.any((p) => p is Map && p['id'].toString() == selectedPlan)) selectedPlan = null;
      if (selectedPlan != null) _recalcExpiry();
      loadingMeta = false;
    });
  }

  double get _planAmount {
    if (selectedPlan == null) return 0;
    try {
      final plan = plans.firstWhere((p) => p is Map && p['id'].toString() == selectedPlan) as Map;
      return double.tryParse(plan['amount'].toString()) ?? 0;
    } catch (_) {
      return 0;
    }
  }

  double get _classFee {
    if (selectedClass == null) return 0;
    try {
      final cls = classes.firstWhere((c) => c is Map && c['id'].toString() == selectedClass) as Map;
      return double.tryParse((cls['fees'] ?? 0).toString()) ?? 0;
    } catch (_) {
      return 0;
    }
  }

  int _planMonths(Map plan) {
    final pkg = (plan['package'] ?? '').toString().toLowerCase().trim();
    if (pkg.isEmpty) return 1;
    final n = int.tryParse(pkg);
    if (n != null && n > 0) return n;
    // "half-yearly" contains "year" — check it first.
    if (pkg.contains('half') || pkg.contains('6')) return 6;
    if (pkg.contains('year') || pkg.contains('annual') || pkg.contains('12')) return 12;
    if (pkg.contains('quarter') || pkg.contains('3')) return 3;
    if (pkg.contains('2 month') || pkg.contains('bimonth')) return 2;
    if (pkg.contains('week')) return 0;
    return 1;
  }

  DateTime _addMonthsNoOverflow(DateTime start, int months) {
    final targetMonth = start.month + months;
    final year = start.year + ((targetMonth - 1) ~/ 12);
    final month = ((targetMonth - 1) % 12) + 1;
    final lastDay = DateTime(year, month + 1, 0).day;
    return DateTime(year, month, start.day > lastDay ? lastDay : start.day);
  }

  void _recalcExpiry() {
    if (selectedPlan == null || startDate == null) return;
    Map? plan;
    try {
      plan = plans.firstWhere((p) => p is Map && p['id'].toString() == selectedPlan) as Map;
    } catch (_) {
      plan = null;
    }
    if (plan == null) return;
    final months = _planMonths(plan);
    if (months <= 0) return;
    // Duration + active plan offer bonus days (server recomputes the same via PlanExpiry).
    _appliedBonus = PlanOfferUtils.activeBonusDays(plan);
    _appliedOfferText = PlanOfferUtils.activeOfferText(plan);
    expiryDate = _addMonthsNoOverflow(startDate!, months).subtract(const Duration(days: 1)).add(Duration(days: _appliedBonus));
  }

  int _appliedBonus = 0;
  String? _appliedOfferText;

  double get _regFee => double.tryParse(regFeeCtrl.text.trim()) ?? 0;
  /// Discount can be typed as an amount (₹) or a percentage (%) of the subtotal.
  /// The API always receives the resolved ₹ amount.
  bool discountIsPercent = false;
  double get _discountInput => double.tryParse(discountCtrl.text.trim()) ?? 0;
  double get _discount {
    if (!discountIsPercent) return _discountInput;
    final pct = _discountInput.clamp(0, 100).toDouble();
    return double.parse((_subtotal * pct / 100).toStringAsFixed(2));
  }

  Widget _discountUnitToggle() {
    final t = context.tokens;
    Widget seg(String label, bool pct) {
      final sel = discountIsPercent == pct;
      return GestureDetector(
        onTap: () => setState(() { discountIsPercent = pct; }),
        child: AnimatedContainer(
          duration: const Duration(milliseconds: 150),
          width: 34, height: 30,
          alignment: Alignment.center,
          decoration: BoxDecoration(
            color: sel ? AppTheme.brand : Colors.transparent,
            borderRadius: BorderRadius.circular(9),
          ),
          child: Text(label, style: TextStyle(fontSize: 13.5, fontWeight: FontWeight.w800, color: sel ? Colors.white : t.textTertiary)),
        ),
      );
    }
    return Padding(
      padding: const EdgeInsets.only(right: 8),
      child: Container(
        padding: const EdgeInsets.all(3),
        decoration: BoxDecoration(color: t.surfaceAlt, borderRadius: BorderRadius.circular(12), border: Border.all(color: t.border)),
        child: Row(mainAxisSize: MainAxisSize.min, children: [seg('₹', false), seg('%', true)]),
      ),
    );
  }
  double get _paid => paymentRows.fold<double>(0, (sum, row) => sum + row.amount);
  double get _subtotal => _planAmount + _classFee + _regFee;
  double get _total => math.max(0, _subtotal - _discount);
  double get _balance => _total - _paid;

  String _dateYmd(DateTime d) => '${d.year}-${d.month.toString().padLeft(2, '0')}-${d.day.toString().padLeft(2, '0')}';

  String _friendlyError(dynamic e) {
    final msg = e.toString();
    if (msg.contains('connection') || msg.contains('SocketException') || msg.contains('Connection refused')) return 'No internet. Check connection.';
    if (msg.contains('401')) return 'Session expired. Login again.';
    try {
      final data = (e as dynamic).response?.data;
      if (data is Map && data['error'] != null) return data['error'].toString();
      if (data is Map && data['message'] != null) return data['message'].toString();
    } catch (_) {}
    return 'Failed. Please try again.';
  }

  List<Map<String, dynamic>> _paymentPayload() {
    return paymentRows
        .where((row) => row.amount > 0)
        .map((row) => {
              'amount': row.amount,
              'payment_type': row.method,
              'payment_date': startDate != null ? _dateYmd(startDate!) : _dateYmd(DateTime.now()),
            })
        .toList();
  }

  Future<void> _submit() async {
    if (nameCtrl.text.trim().isEmpty) {
      Toast.error(context, 'Name required');
      return;
    }
    final phone = phoneCtrl.text.trim();
    if (phone.isEmpty || phone.length != 10 || !RegExp(r'^[6-9]').hasMatch(phone)) {
      Toast.error(context, 'Enter valid 10 digit phone');
      return;
    }
    if (_phoneTakenMessage != null) {
      Toast.error(context, _phoneTakenMessage!);
      return;
    }
    if (selectedPlan == null || selectedPlan == '0' || selectedPlan!.isEmpty) {
      Toast.error(context, 'Please select a membership plan');
      return;
    }
    if (_discount < 0 || _discount > _subtotal) {
      Toast.error(context, 'Discount cannot exceed subtotal ₹${_subtotal.toStringAsFixed(0)}');
      return;
    }
    if (_paid > _total) {
      Toast.error(context, 'Total payment cannot exceed due amount ₹${_total.toStringAsFixed(0)}');
      return;
    }

    setState(() => submitting = true);
    try {
      final api = ref.read(apiClientProvider);
      final payments = _paymentPayload();
      final created = await api.createMember({
        'name': nameCtrl.text.trim(),
        'email': emailCtrl.text.trim(),
        'phone_number': phoneCtrl.text.trim(),
        'address': addressCtrl.text.trim(),
        'city': cityCtrl.text.trim(),
        'dob': dob != null ? _dateYmd(dob!) : null,
        'gender': gender,
        'membership_plan': int.tryParse(selectedPlan ?? '0') ?? 0,
        'trainer_assign': _trainersAllowed ? (int.tryParse(selectedTrainer ?? '0') ?? 0) : 0,
        'class_id': _classesAllowed ? (int.tryParse(selectedClass ?? '0') ?? 0) : 0,
        'category': int.tryParse(selectedCategory ?? '0') ?? 0,
        'membership_start_date': startDate != null ? _dateYmd(startDate!) : null,
        'membership_expiry_date': expiryDate != null ? _dateYmd(expiryDate!) : null,
        'paid_amount': _paid,
        'payments': payments,
        'registration_fee': _regFee,
        'discount_amount': _discount,
        'payment_method': payments.isNotEmpty ? payments.first['payment_type'] : 'cash',
        'fitness_goal': _fitnessGoalPrefill ?? '',
      });

      // Upload captured Aadhaar documents (optional) after the member exists.
      final memberId = int.tryParse(((created['member'] is Map ? created['member']['id'] : null) ?? created['member_id'] ?? created['id'] ?? '').toString());
      if (memberId != null && (_aadhaarFront != null || _aadhaarBack != null)) {
        await _uploadDocuments(memberId);
      }

      // Close the enquiry loop: link the new member to the lead.
      if (memberId != null && widget.enquiryId != null) {
        try {
          await api.markEnquiryConverted(widget.enquiryId!, memberId);
        } catch (_) {
          // Member is created regardless; the lead can be linked again from the web panel.
        }
      }

      if (mounted) {
        Toast.success(context, widget.enquiryId != null ? 'Member added & enquiry converted 🎉' : 'Member added successfully');
        Navigator.pop(context, true);
      }
    } catch (e) {
      if (mounted) Toast.error(context, _friendlyError(e));
    } finally {
      if (mounted) setState(() => submitting = false);
    }
  }

  /// Payment methods available for split parts. Each method may be used once,
  /// so the number of parts is capped at this list's length.
  static const List<(String, String)> _methods = [('cash', 'Cash'), ('upi', 'UPI'), ('card', 'Card'), ('online', 'Online')];

  String? _firstUnusedMethod({_MemberPaymentRow? except}) {
    final used = paymentRows.where((r) => r != except).map((r) => r.method).toSet();
    for (final m in _methods) { if (!used.contains(m.$1)) return m.$1; }
    return null;
  }

  bool get _canAddPart => paymentRows.length < _methods.length;

  void _addPaymentRow() {
    final m = _firstUnusedMethod();
    if (m == null) { Toast.error(context, 'All payment methods already used'); return; }
    setState(() => paymentRows.add(_MemberPaymentRow(method: m)));
  }

  void _removePaymentRow(int index) {
    if (paymentRows.length <= 2) return; // split needs at least two parts
    final row = paymentRows.removeAt(index);
    row.dispose();
    setState(() {});
  }

  /// Payment mode: 'cash' | 'upi' | 'split'. Single modes keep exactly one
  /// row with that method; split keeps 2+ rows, each with a DIFFERENT method.
  String payMode = 'cash';

  void _setPayMode(String mode) {
    setState(() {
      payMode = mode;
      if (mode == 'split') {
        // Deduplicate methods across existing rows, then ensure at least two parts.
        final seen = <String>{};
        for (final r in paymentRows) {
          if (!seen.add(r.method)) r.method = _firstUnusedMethod(except: r) ?? r.method;
          seen.add(r.method);
        }
        while (paymentRows.length < 2) {
          final m = _firstUnusedMethod();
          if (m == null) break;
          paymentRows.add(_MemberPaymentRow(method: m));
        }
      } else {
        // Collapse to a single row, preserving the total already typed.
        final total = _paid;
        while (paymentRows.length > 1) paymentRows.removeLast().dispose();
        paymentRows.first.method = mode;
        if (total > 0) paymentRows.first.amountCtrl.text = total.toStringAsFixed(total.truncateToDouble() == total ? 0 : 2);
      }
    });
  }

  Widget _payModeChip(String mode, String label, IconData icon) {
    final sel = payMode == mode;
    return Expanded(
      child: InkWell(
        borderRadius: BorderRadius.circular(12),
        onTap: () => _setPayMode(mode),
        child: AnimatedContainer(
          duration: const Duration(milliseconds: 160),
          padding: const EdgeInsets.symmetric(vertical: 10),
          decoration: BoxDecoration(
            color: sel ? AppTheme.success.withOpacity(0.12) : context.tokens.surfaceAlt,
            borderRadius: BorderRadius.circular(12),
            border: Border.all(color: sel ? AppTheme.success : context.tokens.border, width: sel ? 1.5 : 1),
          ),
          child: Column(mainAxisSize: MainAxisSize.min, children: [
            Icon(icon, size: 20, color: sel ? AppTheme.success : context.tokens.textTertiary),
            const SizedBox(height: 4),
            Text(label, style: context.typo.labelMedium?.copyWith(fontWeight: FontWeight.w700, color: sel ? AppTheme.success : context.tokens.textSecondary)),
          ]),
        ),
      ),
    );
  }

  /// Trainer / class are optional — a leading "None" item lets staff deselect.
  List<DropdownMenuItem<String>> _optionalItems(Iterable<Map> rows, String Function(Map) label, String noneLabel) {
    return [
      DropdownMenuItem<String>(value: '', child: Text(noneLabel, style: TextStyle(color: context.tokens.textTertiary))),
      ...rows.map((r) => DropdownMenuItem<String>(value: r['id'].toString(), child: Text(label(r), overflow: TextOverflow.ellipsis))),
    ];
  }

  @override
  Widget build(BuildContext context) {
    final planItems = _planItems();
    return Scaffold(
      appBar: AppBar(title: Text(widget.enquiryId != null ? 'Convert to Member' : 'Add Member')),
      bottomNavigationBar: const AppBottomNav(selected: 1),
      body: loadingMeta
          ? const Center(child: CircularProgressIndicator())
          : SingleChildScrollView(
              padding: EdgeInsets.fromLTRB(16, 8, 16, 40 + MediaQuery.of(context).padding.bottom),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  _card('Personal Info', Icons.person_rounded, AppTheme.brand, [
                    TextField(controller: nameCtrl, decoration: const InputDecoration(labelText: 'Full Name*', prefixIcon: Icon(Icons.person_outline_rounded))),
                    const SizedBox(height: 12),
                    TextField(
                      controller: phoneCtrl,
                      keyboardType: TextInputType.number,
                      inputFormatters: [FilteringTextInputFormatter.digitsOnly, LengthLimitingTextInputFormatter(10)],
                      onChanged: (_) { setState(() {}); _onPhoneChanged(); },
                      decoration: InputDecoration(
                        labelText: 'Phone*',
                        prefixIcon: const Icon(Icons.phone_rounded),
                        counterText: '',
                        suffixIcon: _phoneChecking
                            ? const Padding(padding: EdgeInsets.all(12), child: SizedBox(width: 18, height: 18, child: CircularProgressIndicator(strokeWidth: 2)))
                            : phoneCtrl.text.length == 10 && _phoneTakenMessage == null ? const Icon(Icons.check_circle_rounded, color: AppTheme.success, size: 20) : null,
                        errorText: _phoneTakenMessage ??
                            (phoneCtrl.text.isEmpty || phoneCtrl.text.length == 10 ? null : 'Enter 10 digit number (${phoneCtrl.text.length}/10)'),
                      ),
                    ),
                    // Number belonged to a member who left this gym → offer Rejoin (keeps history).
                    if (_leftMatch != null) ...[
                      const SizedBox(height: 10),
                      Container(
                        padding: const EdgeInsets.all(12),
                        decoration: BoxDecoration(
                          color: const Color(0xFF6B7280).withOpacity(0.08),
                          borderRadius: BorderRadius.circular(14),
                          border: Border.all(color: const Color(0xFF6B7280).withOpacity(0.3)),
                        ),
                        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                          Row(children: [
                            const Icon(Icons.history_rounded, size: 18, color: Color(0xFF6B7280)),
                            const SizedBox(width: 8),
                            Expanded(child: Text(
                              '${_leftMatch!['name']} used this number and left on ${_leftMatch!['left_at'] ?? '—'}.',
                              style: context.typo.bodySmall?.copyWith(fontWeight: FontWeight.w700),
                            )),
                          ]),
                          const SizedBox(height: 10),
                          Row(children: [
                            Expanded(child: FireButton(label: 'Rejoin with history', icon: Icons.replay_rounded, onPressed: _rejoinLeftMember)),
                            const SizedBox(width: 8),
                            TextButton(onPressed: () => setState(() => _leftMatch = null), child: const Text('Create new')),
                          ]),
                        ]),
                      ),
                    ],
                    const SizedBox(height: 12),
                    TextField(controller: emailCtrl, decoration: const InputDecoration(labelText: 'Email optional', prefixIcon: Icon(Icons.email_outlined)), keyboardType: TextInputType.emailAddress),
                    const SizedBox(height: 12),
                    Row(children: [
                      Expanded(child: _dateTile('DOB', dob, onTap: () async { final d = await showDatePicker(context: context, initialDate: dob ?? DateTime(1995, 1, 1), firstDate: DateTime(1950), lastDate: DateTime.now()); if (d != null) setState(() => dob = d); })),
                      const SizedBox(width: 12),
                      Expanded(child: DropdownButtonFormField<String>(value: gender, decoration: const InputDecoration(labelText: 'Gender', prefixIcon: Icon(Icons.wc_rounded)), items: const [DropdownMenuItem(value: 'male', child: Text('Male')), DropdownMenuItem(value: 'female', child: Text('Female')), DropdownMenuItem(value: 'other', child: Text('Other'))], onChanged: (v) => setState(() => gender = v ?? 'male'))),
                    ]),
                    const SizedBox(height: 12),
                    TextField(controller: addressCtrl, decoration: const InputDecoration(labelText: 'Address', prefixIcon: Icon(Icons.location_on_outlined))),
                    const SizedBox(height: 12),
                    TextField(controller: cityCtrl, decoration: const InputDecoration(labelText: 'City', prefixIcon: Icon(Icons.location_city_rounded))),
                  ]),
                  const SizedBox(height: 14),
                  _card('Membership', Icons.card_membership_rounded, AppTheme.info, [
                    DropdownButtonFormField<String>(
                      value: _validSelectedPlan,
                      isExpanded: true,
                      decoration: const InputDecoration(labelText: 'Membership Plan*', prefixIcon: Icon(Icons.card_membership_rounded)),
                      hint: Text(planItems.isEmpty ? 'No plans found' : 'Select Plan'),
                      items: planItems,
                      onChanged: planItems.isEmpty ? null : (v) => setState(() { selectedPlan = v; _recalcExpiry(); }),
                    ),
                    const SizedBox(height: 12),
                    if (_trainersAllowed) ...[
                      DropdownButtonFormField<String>(
                        value: selectedTrainer,
                        isExpanded: true,
                        decoration: const InputDecoration(labelText: 'Assign Trainer (optional)', prefixIcon: Icon(Icons.sports_martial_arts_rounded)),
                        hint: const Text('Select Trainer'),
                        items: _optionalItems(trainers.whereType<Map>(), (t) => t['name']?.toString() ?? 'Trainer', 'None'),
                        onChanged: (v) => setState(() => selectedTrainer = (v == null || v.isEmpty) ? null : v),
                      ),
                      const SizedBox(height: 12),
                    ],
                    if (_classesAllowed) ...[
                      DropdownButtonFormField<String>(
                        value: selectedClass,
                        isExpanded: true,
                        decoration: const InputDecoration(labelText: 'Choose Class (optional)', prefixIcon: Icon(Icons.self_improvement_rounded)),
                        hint: const Text('Select Class'),
                        items: _optionalItems(classes.whereType<Map>(), (c) => '${c['title']} - ₹${c['fees'] ?? 0}', 'None'),
                        onChanged: (v) => setState(() => selectedClass = (v == null || v.isEmpty) ? null : v),
                      ),
                      const SizedBox(height: 12),
                    ],
                    Row(children: [
                      Expanded(child: _dateTile('Start Date', startDate, onTap: () async { final d = await showDatePicker(context: context, initialDate: startDate ?? DateTime.now(), firstDate: DateTime(2020), lastDate: DateTime(2030)); if (d != null) setState(() { startDate = d; _recalcExpiry(); }); })),
                      const SizedBox(width: 12),
                      // Expiry is derived from plan + start date — read only.
                      Expanded(child: _dateTile('Expiry Date', expiryDate, locked: true, empty: '—')),
                    ]),
                    if (_appliedBonus > 0 && _validSelectedPlan != null) ...[
                      const SizedBox(height: 10),
                      Container(
                        padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 9),
                        decoration: BoxDecoration(color: AppTheme.brand.withOpacity(0.08), borderRadius: BorderRadius.circular(12), border: Border.all(color: AppTheme.brand.withOpacity(0.3))),
                        child: Row(children: [
                          const Icon(Icons.card_giftcard_rounded, size: 16, color: AppTheme.brand),
                          const SizedBox(width: 8),
                          Expanded(child: Text('${_appliedOfferText ?? '+$_appliedBonus days free'} — included in expiry', style: context.typo.bodySmall?.copyWith(color: AppTheme.brand, fontWeight: FontWeight.w700))),
                        ]),
                      ),
                    ],
                  ]),
                  const SizedBox(height: 14),
                  _card('Payments', Icons.payments_rounded, AppTheme.success, [
                    TextField(controller: regFeeCtrl, decoration: const InputDecoration(labelText: 'Registration Fee', prefixIcon: Icon(Icons.how_to_reg_rounded), prefixText: '₹ '), keyboardType: TextInputType.number, onChanged: (_) => setState(() {})),
                    const SizedBox(height: 12),
                    TextField(
                      controller: discountCtrl,
                      decoration: InputDecoration(
                        labelText: 'Discount',
                        prefixIcon: const Icon(Icons.local_offer_rounded),
                        prefixText: discountIsPercent ? null : '₹ ',
                        suffixIcon: _discountUnitToggle(),
                        suffixIconConstraints: const BoxConstraints(minWidth: 0, minHeight: 0),
                        helperText: discountIsPercent && _discountInput > 0
                            ? '${_discountInput.toStringAsFixed(_discountInput.truncateToDouble() == _discountInput ? 0 : 1)}% of ₹${_subtotal.toStringAsFixed(0)} = ₹${_discount.toStringAsFixed(0)}'
                            : 'Discount cannot exceed subtotal',
                      ),
                      keyboardType: const TextInputType.numberWithOptions(decimal: true),
                      onChanged: (_) => setState(() {}),
                    ),
                    const SizedBox(height: 14),
                    Text('Payment Method', style: context.typo.labelMedium?.copyWith(color: context.tokens.textSecondary, fontWeight: FontWeight.w700)),
                    const SizedBox(height: 8),
                    Row(children: [
                      _payModeChip('cash', 'Cash', Icons.payments_outlined),
                      const SizedBox(width: 8),
                      _payModeChip('upi', 'UPI', Icons.qr_code_2_rounded),
                      const SizedBox(width: 8),
                      _payModeChip('split', 'Split', Icons.call_split_rounded),
                    ]),
                    const SizedBox(height: 14),
                    if (payMode != 'split')
                      TextField(
                        controller: paymentRows.first.amountCtrl,
                        decoration: InputDecoration(
                          labelText: 'Amount Paid (${payMode == 'upi' ? 'UPI' : 'Cash'})',
                          prefixIcon: Icon(payMode == 'upi' ? Icons.qr_code_2_rounded : Icons.payments_outlined),
                          prefixText: '₹ ',
                          helperText: 'Leave empty if nothing paid now',
                          suffixIcon: _total > 0 && _paid != _total
                              ? TextButton(onPressed: () => setState(() => paymentRows.first.amountCtrl.text = _total.toStringAsFixed(0)), child: const Text('Full'))
                              : null,
                        ),
                        keyboardType: TextInputType.number,
                        onChanged: (_) => setState(() {}),
                      )
                    else ...[
                      ...paymentRows.asMap().entries.map((entry) => _paymentRow(entry.key, entry.value)),
                      Row(children: [
                        OutlinedButton.icon(onPressed: _canAddPart ? _addPaymentRow : null, icon: const Icon(Icons.add_rounded, size: 18), label: Text(_canAddPart ? 'Add part' : 'Max ${_methods.length} parts')),
                        const Spacer(),
                        Text('Paid ₹${_paid.toStringAsFixed(0)} / ₹${_total.toStringAsFixed(0)}', style: context.typo.bodySmall?.copyWith(fontWeight: FontWeight.w700, color: _paid == _total ? AppTheme.success : context.tokens.textSecondary)),
                      ]),
                    ],
                    if (_paid > _total)
                      Padding(padding: const EdgeInsets.only(top: 8), child: Text('Payments exceed total by ₹${(_paid - _total).toStringAsFixed(0)}', style: context.typo.bodySmall?.copyWith(color: AppTheme.danger, fontWeight: FontWeight.w700))),
                  ]),
                  const SizedBox(height: 14),
                  _card('Documents', Icons.badge_rounded, const Color(0xFF6366F1), [
                    Text('Aadhaar Card (optional)', style: context.typo.bodySmall?.copyWith(color: context.tokens.textTertiary)),
                    const SizedBox(height: 12),
                    Row(children: [
                      Expanded(child: _aadhaarTile(isFront: true)),
                      const SizedBox(width: 12),
                      Expanded(child: _aadhaarTile(isFront: false)),
                    ]),
                  ]),
                  const SizedBox(height: 14),
                  _summaryCard(),
                  const SizedBox(height: 22),
                  FireButton(label: 'Add Member  •  ₹${_total.toStringAsFixed(0)}', icon: Icons.check_rounded, loading: submitting, onPressed: submitting ? null : _submit),
                ],
              ),
            ),
    );
  }

  /// Compact single-line date tile for half-width columns. No prefix icon
  /// (it ate the width and pushed the date onto a second line).
  Widget _dateTile(String label, DateTime? d, {VoidCallback? onTap, bool locked = false, String empty = 'Select'}) {
    final text = d != null ? '${d.day.toString().padLeft(2, '0')}-${d.month.toString().padLeft(2, '0')}-${d.year}' : empty;
    return InkWell(
      onTap: onTap,
      child: InputDecorator(
        decoration: InputDecoration(
          labelText: label,
          isDense: true,
          suffixIcon: Icon(locked ? Icons.lock_outline_rounded : Icons.calendar_today_outlined, size: 16),
          suffixIconConstraints: const BoxConstraints(minWidth: 24, minHeight: 0),
        ),
        child: FittedBox(
          fit: BoxFit.scaleDown, alignment: Alignment.centerLeft,
          child: Text(text, maxLines: 1, style: context.typo.bodyLarge?.copyWith(color: d == null ? context.tokens.textTertiary : null)),
        ),
      ),
    );
  }

  Widget _paymentRow(int index, _MemberPaymentRow row) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 10),
      child: Row(children: [
        Expanded(flex: 5, child: TextField(controller: row.amountCtrl, decoration: InputDecoration(labelText: 'Part ${index + 1}', prefixText: '₹ '), keyboardType: TextInputType.number, onChanged: (_) => setState(() {}))),
        const SizedBox(width: 8),
        // Only methods not used by the OTHER parts are offered — no "Cash + Cash".
        Expanded(flex: 5, child: Builder(builder: (_) {
          final usedElsewhere = paymentRows.where((r) => r != row).map((r) => r.method).toSet();
          final items = _methods.where((m) => !usedElsewhere.contains(m.$1)).map((m) => DropdownMenuItem(value: m.$1, child: Text(m.$2))).toList();
          return DropdownButtonFormField<String>(value: row.method, isExpanded: true, decoration: const InputDecoration(labelText: 'Method'), items: items, onChanged: (v) => setState(() => row.method = v ?? row.method));
        })),
        IconButton(onPressed: paymentRows.length <= 2 ? null : () => _removePaymentRow(index), icon: const Icon(Icons.close_rounded), color: AppTheme.danger),
      ]),
    );
  }

  // ── Aadhaar document capture (camera + auto-crop to card ratio) ──
  File? _aadhaarFor(bool isFront) => isFront ? _aadhaarFront : _aadhaarBack;

  void _setAadhaar(bool isFront, File? file) {
    setState(() {
      if (isFront) {
        _aadhaarFront = file;
      } else {
        _aadhaarBack = file;
      }
    });
  }

  Future<void> _captureAadhaar(bool isFront) async {
    try {
      // Capture + downscale/compress the source photo (Aadhaar text only
      // needs ~1600px) so the upload stays small and fast.
      final image = await ImagePicker().pickImage(
        source: ImageSource.camera,
        imageQuality: 80,
        maxWidth: 1600,
        maxHeight: 1000,
      );
      if (image == null) return;
      // Crop to the Aadhaar card aspect ratio (85.6mm × 54mm ≈ 1.59:1).
      final cropped = await ImageCropper().cropImage(
        sourcePath: image.path,
        aspectRatio: const CropAspectRatio(ratioX: 159, ratioY: 100),
        uiSettings: [
          AndroidUiSettings(
            toolbarTitle: isFront ? 'Crop Aadhaar Front' : 'Crop Aadhaar Back',
            lockAspectRatio: true,
          ),
          IOSUiSettings(title: isFront ? 'Crop Aadhaar Front' : 'Crop Aadhaar Back', aspectRatioLockEnabled: true),
        ],
      );
      if (cropped == null) return;
      if (mounted) _setAadhaar(isFront, File(cropped.path));
    } catch (e) {
      if (mounted) Toast.error(context, 'Could not capture document');
    }
  }

  Widget _aadhaarTile({required bool isFront}) {
    final file = _aadhaarFor(isFront);
    final label = isFront ? 'Aadhaar Front' : 'Aadhaar Back';
    final icon = isFront ? Icons.badge_outlined : Icons.badge_rounded;
    return Container(
      height: 150,
      clipBehavior: Clip.antiAlias,
      decoration: BoxDecoration(
        color: context.tokens.surfaceAlt,
        borderRadius: BorderRadius.circular(16),
        border: Border.all(color: file != null ? AppTheme.success.withOpacity(.5) : context.tokens.border),
      ),
      child: file != null
          ? Stack(fit: StackFit.expand, children: [
              Image.file(file, fit: BoxFit.cover),
              Positioned(top: 6, right: 6, child: GestureDetector(
                onTap: () => _setAadhaar(isFront, null),
                child: Container(
                  padding: const EdgeInsets.all(5),
                  decoration: const BoxDecoration(color: Colors.black54, shape: BoxShape.circle),
                  child: const Icon(Icons.close_rounded, size: 14, color: Colors.white),
                ),
              )),
              Positioned(bottom: 0, left: 0, right: 0, child: Container(
                padding: const EdgeInsets.symmetric(vertical: 5),
                color: Colors.black54,
                child: Row(mainAxisAlignment: MainAxisAlignment.center, children: [
                  const Icon(Icons.check_circle_rounded, size: 13, color: AppTheme.success),
                  const SizedBox(width: 4),
                  Text(label, style: const TextStyle(color: Colors.white, fontSize: 10.5, fontWeight: FontWeight.w700)),
                ]),
              )),
            ])
          : InkWell(
              onTap: () => _captureAadhaar(isFront),
              child: Column(mainAxisAlignment: MainAxisAlignment.center, children: [
                Icon(icon, size: 30, color: context.tokens.textTertiary),
                const SizedBox(height: 8),
                Padding(
                  padding: const EdgeInsets.symmetric(horizontal: 12),
                  child: Text(label, textAlign: TextAlign.center, style: context.typo.labelMedium?.copyWith(color: context.tokens.textSecondary, fontWeight: FontWeight.w700)),
                ),
                const SizedBox(height: 4),
                Text('Tap to capture', style: context.typo.labelSmall?.copyWith(color: context.tokens.textTertiary, fontSize: 9.5)),
              ]),
            ),
    );
  }

  /// Uploads captured documents after the member is created, showing a
  /// non-dismissible progress dialog (back is disabled) with live percentage.
  Future<void> _uploadDocuments(int memberId) async {
    final pending = <(String, File)>[
      if (_aadhaarFront != null) ('aadhaar_front', _aadhaarFront!),
      if (_aadhaarBack != null) ('aadhaar_back', _aadhaarBack!),
    ];
    if (pending.isEmpty || !mounted) return;

    double overall = 0;
    String stageLabel = 'Preparing…';
    StateSetter? setDialog;

    showDialog<void>(
      context: context,
      barrierDismissible: false,
      builder: (_) => PopScope(
        canPop: false,
        child: StatefulBuilder(
          builder: (ctx, setD) {
            setDialog = setD;
            final pct = (overall * 100).clamp(0, 100).toInt();
            final done = pct >= 100;
            return AlertDialog(
              title: Text(done ? 'Done' : 'Saving documents'),
              content: Column(mainAxisSize: MainAxisSize.min, children: [
                Text(done ? 'Documents saved successfully' : stageLabel,
                    style: context.typo.bodySmall?.copyWith(color: context.tokens.textSecondary)),
                const SizedBox(height: 16),
                ClipRRect(
                  borderRadius: BorderRadius.circular(6),
                  child: LinearProgressIndicator(value: overall.clamp(0.0, 1.0).toDouble(), minHeight: 8, backgroundColor: context.tokens.surfaceAlt, color: AppTheme.brand),
                ),
                const SizedBox(height: 10),
                Text('$pct%', style: context.typo.titleMedium?.copyWith(fontWeight: FontWeight.w800)),
                if (!done) ...[
                  const SizedBox(height: 10),
                  Text('Please wait, do not press back', style: context.typo.labelSmall?.copyWith(color: context.tokens.textTertiary)),
                ],
              ]),
            );
          },
        ),
      ),
    );

    void update(double v, String label) {
      overall = v.clamp(0.0, 1.0).toDouble();
      stageLabel = label;
      setDialog?.call(() {});
    }

    try {
      final api = ref.read(apiClientProvider);
      final per = 1.0 / pending.length;
      for (var i = 0; i < pending.length; i++) {
        final (docType, file) = pending[i];
        final base = i * per;
        update(base, docType == 'aadhaar_front' ? 'Uploading Aadhaar Front…' : 'Uploading Aadhaar Back…');
        await api.uploadMemberDocument(memberId, docType, file, onProgress: (sent, total) {
          final frac = total > 0 ? (sent / total) : 0.0;
          update(base + frac * per, docType == 'aadhaar_front' ? 'Uploading Aadhaar Front…' : 'Uploading Aadhaar Back…');
        });
      }
      update(1.0, 'Documents saved successfully');
      await Future.delayed(const Duration(milliseconds: 700));
    } catch (_) {
      // Documents are optional — a failed upload must not fail the member add.
    }

    if (mounted) Navigator.of(context, rootNavigator: true).pop();
  }

  Widget _card(String title, IconData icon, Color color, List<Widget> children) {
    return SurfaceCard(
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Row(children: [IconBadge(icon, color: color, size: 34, iconSize: 17), const SizedBox(width: 10), Text(title, style: context.typo.titleMedium)]),
        const SizedBox(height: 16),
        ...children,
      ]),
    );
  }

  Widget _summaryCard() {
    return Container(
      padding: const EdgeInsets.all(18),
      decoration: BoxDecoration(gradient: AppTheme.darkHeroGradient, borderRadius: BorderRadius.circular(22)),
      child: Column(children: [
        _sumRow('Plan Amount', _planAmount),
        if (_classesAllowed) _sumRow('Class Fee', _classFee),
        _sumRow('Registration Fee', _regFee),
        _sumRow('Subtotal', _subtotal),
        if (_discount > 0) _sumRow('Discount', -_discount, color: AppTheme.warning),
        Divider(height: 22, color: Colors.white.withOpacity(0.12)),
        _sumRow('Total After Discount', _total, bold: true),
        const SizedBox(height: 8),
        _sumRow('Paid', _paid, color: AppTheme.success),
        const SizedBox(height: 12),
        Container(
          padding: const EdgeInsets.all(12),
          decoration: BoxDecoration(color: (_balance > 0 ? AppTheme.danger : AppTheme.success).withOpacity(0.18), borderRadius: BorderRadius.circular(12)),
          child: Row(mainAxisAlignment: MainAxisAlignment.spaceBetween, children: [
            Text(_balance > 0 ? 'Balance Due' : 'Fully Paid', style: GoogleFonts.poppins(fontSize: 13, fontWeight: FontWeight.w700, color: _balance > 0 ? AppTheme.danger : AppTheme.success)),
            Text('₹${_balance.abs().toStringAsFixed(0)}', style: GoogleFonts.spaceGrotesk(fontSize: 16, fontWeight: FontWeight.w700, color: _balance > 0 ? AppTheme.danger : AppTheme.success)),
          ]),
        ),
      ]),
    );
  }

  Widget _sumRow(String label, double value, {bool bold = false, Color? color}) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 3),
      child: Row(mainAxisAlignment: MainAxisAlignment.spaceBetween, children: [
        Text(label, style: GoogleFonts.poppins(fontSize: bold ? 14 : 12.5, fontWeight: bold ? FontWeight.w700 : FontWeight.w500, color: color ?? Colors.white.withOpacity(bold ? 1 : 0.7))),
        Text('₹${value.toStringAsFixed(0)}', style: GoogleFonts.spaceGrotesk(fontSize: bold ? 16 : 13.5, fontWeight: FontWeight.w700, color: color ?? Colors.white)),
      ]),
    );
  }
}
