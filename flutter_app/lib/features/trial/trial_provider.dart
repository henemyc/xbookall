import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:gymxbook/core/api/api_client.dart';
import 'package:gymxbook/core/providers/nav_provider.dart';
import 'package:gymxbook/features/auth/providers/auth_provider.dart';
import 'package:gymxbook/features/members/providers/members_provider.dart';
import 'package:gymxbook/features/members/screens/add_member_screen.dart';
import 'package:gymxbook/features/subscription/screens/subscription_screen.dart';
import 'package:url_launcher/url_launcher.dart';

/// Guided-trial state mirrored from GET /v1/trial/progress.
class TrialState {
  final bool loaded;
  final String phase; // trial | readonly | locked | paid | grace
  final String kind; // trial | paid — which wording to use for readonly/locked
  final String? graceEndsAt; // paid gyms: last day of full access after expiry
  final int? daysLeft;
  final int trialDay;
  final int daysEarned;
  final int bonusAvailable;
  final int maxDays;
  final int stepsTotal;
  final int stepsDone;
  final List<Map<String, dynamic>> steps;
  final List<Map<String, dynamic>> newlyAwarded;
  final Map<String, dynamic> ledger;
  final Map<String, dynamic>? offer;
  final bool showChecklist;
  final String? endsAt;
  final String? readonlyEndsAt;
  final String supportPhone;

  const TrialState({
    this.loaded = false,
    this.phase = 'paid',
    this.kind = 'paid',
    this.graceEndsAt,
    this.daysLeft,
    this.trialDay = 1,
    this.daysEarned = 0,
    this.bonusAvailable = 0,
    this.maxDays = 21,
    this.stepsTotal = 0,
    this.stepsDone = 0,
    this.steps = const [],
    this.newlyAwarded = const [],
    this.ledger = const {},
    this.offer,
    this.showChecklist = false,
    this.endsAt,
    this.readonlyEndsAt,
    this.supportPhone = '',
  });

  /// True for gyms on the free trial (any trial phase). Expired PAID gyms
  /// share the readonly/locked phases but are NOT trials — use [isPaidKind].
  bool get isTrial => kind == 'trial';
  bool get isPaidKind => kind == 'paid';
  bool get isGrace => phase == 'grace';
  bool get isReadonly => phase == 'readonly';
  bool get isLocked => phase == 'locked';
  bool get isPaused => isReadonly || isLocked;
  /// Anything other than a healthy active paid plan.
  bool get needsAttention => phase != 'paid';

  factory TrialState.fromMap(Map<String, dynamic> m) {
    List<Map<String, dynamic>> list(dynamic v) =>
        v is List ? v.whereType<Map>().map((e) => Map<String, dynamic>.from(e)).toList() : const [];
    int i(dynamic v, [int d = 0]) => v == null ? d : (int.tryParse(v.toString()) ?? d);
    return TrialState(
      loaded: true,
      phase: (m['phase'] ?? 'paid').toString(),
      // Older servers don't send `kind`; infer it: anything but 'paid' was a trial then.
      kind: (m['kind'] ?? (m['is_trial'] == true || !['paid', 'grace'].contains((m['phase'] ?? 'paid').toString()) ? 'trial' : 'paid')).toString(),
      graceEndsAt: m['grace_ends_at']?.toString(),
      daysLeft: m['days_left'] == null ? null : int.tryParse(m['days_left'].toString()),
      trialDay: i(m['trial_day'], 1),
      daysEarned: i(m['days_earned']),
      bonusAvailable: i(m['bonus_available']),
      maxDays: i(m['max_days'], 21),
      stepsTotal: i(m['steps_total']),
      stepsDone: i(m['steps_done']),
      steps: list(m['steps']),
      newlyAwarded: list(m['newly_awarded']),
      ledger: m['ledger'] is Map ? Map<String, dynamic>.from(m['ledger']) : const {},
      offer: m['offer'] is Map ? Map<String, dynamic>.from(m['offer']) : null,
      showChecklist: m['show_checklist'] == true,
      endsAt: m['ends_at']?.toString(),
      readonlyEndsAt: m['readonly_ends_at']?.toString(),
      supportPhone: (m['support_phone'] ?? '').toString(),
    );
  }

  TrialState copyWith({String? phase, List<Map<String, dynamic>>? newlyAwarded}) => TrialState(
        loaded: loaded,
        phase: phase ?? this.phase,
        kind: kind,
        graceEndsAt: graceEndsAt,
        daysLeft: daysLeft,
        trialDay: trialDay,
        daysEarned: daysEarned,
        bonusAvailable: bonusAvailable,
        maxDays: maxDays,
        stepsTotal: stepsTotal,
        stepsDone: stepsDone,
        steps: steps,
        newlyAwarded: newlyAwarded ?? this.newlyAwarded,
        ledger: ledger,
        offer: offer,
        showChecklist: showChecklist,
        endsAt: endsAt,
        readonlyEndsAt: readonlyEndsAt,
        supportPhone: supportPhone,
      );
}

class TrialNotifier extends StateNotifier<TrialState> {
  final Ref ref;
  StreamSubscription<String>? _lockSub;

  TrialNotifier(this.ref) : super(const TrialState()) {
    // Seed from /me if the auth payload already carries it (avoids a flash).
    final seed = ref.read(authProvider).user?['trial'];
    if (seed is Map) state = TrialState.fromMap(Map<String, dynamic>.from(seed));
    _lockSub = ApiClient.trialLocked.listen((phase) {
      if (state.phase != phase) state = state.copyWith(phase: phase);
      load();
    });
  }

  Future<void> load() async {
    final user = ref.read(authProvider).user;
    final type = (user?['type'] ?? '').toString();
    if (!['admin', 'owner', 'staff'].contains(type)) return;
    try {
      final res = await ref.read(apiClientProvider).getTrialProgress();
      if (!mounted) return;
      state = TrialState.fromMap(res);
    } catch (_) {}
  }

  /// The checklist celebrates each award once; clear after showing.
  void consumeAwards() => state = state.copyWith(newlyAwarded: const []);

  @override
  void dispose() {
    _lockSub?.cancel();
    super.dispose();
  }
}

final trialProvider = StateNotifierProvider<TrialNotifier, TrialState>((ref) => TrialNotifier(ref));

/// Deep-links used by checklist steps and nudges. Keep in sync with
/// TrialService::MILESTONES routes on the server.
Future<void> openTrialRoute(BuildContext context, WidgetRef ref, String route) async {
  switch (route) {
    case 'members_add':
      await Navigator.push(context, MaterialPageRoute(builder: (_) => const AddMemberScreen()));
      break;
    case 'members':
      ref.read(navIndexProvider.notifier).state = 1;
      break;
    case 'members_expiring':
      // "Renew 1 member" → members list pre-filtered to expiring soon.
      try { ref.read(membersProvider.notifier).load(status: 'expiring_14'); } catch (_) {}
      ref.read(navIndexProvider.notifier).state = 1;
      break;
    case 'dashboard':
      ref.read(navIndexProvider.notifier).state = 0;
      break;
    case 'plans':
      ref.read(navIndexProvider.notifier).state = 6;
      break;
    case 'attendance':
      ref.read(navIndexProvider.notifier).state = 2;
      break;
    case 'reports':
      ref.read(navIndexProvider.notifier).state = 3;
      break;
    case 'subscription':
      await Navigator.push(context, MaterialPageRoute(builder: (_) => const SubscriptionScreen()));
      break;
    case 'support_whatsapp':
      var phone = ref.read(trialProvider).supportPhone;
      if (phone.isEmpty) break;
      if (phone.length == 10) phone = '91$phone';
      final uri = Uri.parse('https://wa.me/$phone?text=${Uri.encodeComponent('Hi, please import my members into GymXBook. I will send my register / Excel here.')}');
      try { await launchUrl(uri, mode: LaunchMode.externalApplication); } catch (_) {}
      break;
    default:
      break;
  }
}
