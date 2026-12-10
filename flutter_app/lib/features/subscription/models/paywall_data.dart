/// Plain data for the paywall, parsed once from `GET /subscription/plans`.
/// Keeping this free of Flutter imports lets the UI be rendered in widget
/// tests with hand-made fixtures.
class PaywallData {
  final List<PlanTier> tiers;
  final String? currentTierId;
  final String currentPlanName;
  final int? daysLeft;
  final bool isExpired;
  final String? expiryDate;
  final Map<String, dynamic>? trialOffer; // is_active, seconds_remaining, percent
  final int liveGyms;
  final int defaultMonths;
  final String trialPhase; // trial | readonly | locked | paid | grace
  final String trialKind; // trial | paid
  final Map<String, dynamic> ledger;
  /// Super-admin support number (digits only) — WhatsApp "help me choose" card.
  final String supportPhone;

  const PaywallData({
    required this.tiers,
    this.currentTierId,
    this.currentPlanName = '',
    this.daysLeft,
    this.isExpired = false,
    this.expiryDate,
    this.trialOffer,
    this.liveGyms = 0,
    this.defaultMonths = 12,
    this.trialPhase = 'paid',
    this.trialKind = 'paid',
    this.ledger = const {},
    this.supportPhone = '',
  });

  /// Free-trial gym (any trial phase). Expired paid gyms share the
  /// readonly/locked phases but are not trials.
  bool get isTrial => trialKind == 'trial';
  bool get isPaused => trialPhase == 'readonly' || trialPhase == 'locked';
  bool get isGrace => trialPhase == 'grace';
  bool get expired => isExpired || (daysLeft != null && daysLeft! < 0);
  bool get offerLive => trialOffer != null && trialOffer!['is_active'] == true && offerSeconds > 0;
  int get offerSeconds => int.tryParse((trialOffer?['seconds_remaining'] ?? 0).toString()) ?? 0;
  int? get offerPercent => trialOffer?['percent'] == null ? null : int.tryParse(trialOffer!['percent'].toString());

  int ledgerInt(String k) => int.tryParse((ledger[k] ?? 0).toString()) ?? 0;
  num ledgerNum(String k) => num.tryParse((ledger[k] ?? 0).toString()) ?? 0;

  /// Union of active durations across tiers, ascending.
  List<int> get durations {
    final s = <int>{};
    for (final t in tiers) {
      for (final p in t.prices) {
        if (p.active && p.months > 0) s.add(p.months);
      }
    }
    return s.toList()..sort();
  }

  /// Which plan to open with: current tier → silver → first.
  PlanTier? get defaultTier {
    if (tiers.isEmpty) return null;
    for (final t in tiers) {
      if (currentTierId != null && t.id == currentTierId) return t;
    }
    for (final t in tiers) {
      if (t.code == 'silver' && !t.comingSoon) return t;
    }
    return tiers.first;
  }

  factory PaywallData.fromMap(Map<String, dynamic> m) {
    final tiers = ((m['tiers'] as List?) ?? []).whereType<Map>().map((t) => PlanTier.fromMap(Map<String, dynamic>.from(t))).toList();
    final current = m['current_tier'] is Map ? Map<String, dynamic>.from(m['current_tier']) : null;
    final legacy = m['current_subscription'] is Map ? Map<String, dynamic>.from(m['current_subscription']) : null;
    final tr = m['trial'] is Map ? Map<String, dynamic>.from(m['trial']) : null;
    return PaywallData(
      tiers: tiers,
      currentTierId: current?['id']?.toString(),
      currentPlanName: (current?['name'] ?? legacy?['title'] ?? '').toString(),
      daysLeft: m['days_left'] == null ? null : int.tryParse(m['days_left'].toString()),
      isExpired: m['is_expired'] == true,
      expiryDate: m['subscription_expire_date']?.toString(),
      trialOffer: m['trial_offer'] is Map ? Map<String, dynamic>.from(m['trial_offer']) : null,
      liveGyms: int.tryParse((m['live_gyms'] ?? 0).toString()) ?? 0,
      defaultMonths: int.tryParse((m['default_duration_months'] ?? 12).toString()) ?? 12,
      trialPhase: (tr?['phase'] ?? 'paid').toString(),
      trialKind: (tr?['kind'] ?? (tr?['is_trial'] == true || !['paid', 'grace', null].contains(tr?['phase']?.toString()) ? 'trial' : 'paid')).toString(),
      ledger: tr?['ledger'] is Map ? Map<String, dynamic>.from(tr!['ledger']) : const {},
      supportPhone: (m['support_phone'] ?? tr?['support_phone'] ?? '').toString().replaceAll(RegExp(r'\D'), ''),
    );
  }
}

class PlanTier {
  final String id;
  final String code;
  final String name;
  final String tagline;
  final bool comingSoon;
  final List<PlanPrice> prices;
  final List<PlanFeature> features;
  final Map<String, dynamic> raw;

  const PlanTier({
    required this.id,
    required this.code,
    required this.name,
    required this.tagline,
    required this.comingSoon,
    required this.prices,
    required this.features,
    required this.raw,
  });

  PlanPrice? priceFor(int months) {
    for (final p in prices) {
      if (p.active && p.months == months) return p;
    }
    return null;
  }

  factory PlanTier.fromMap(Map<String, dynamic> m) => PlanTier(
        id: (m['id'] ?? '').toString(),
        code: (m['code'] ?? 'bronze').toString().toLowerCase(),
        name: (m['name'] ?? '').toString(),
        tagline: (m['badge_text'] ?? m['description'] ?? '').toString(),
        comingSoon: m['is_coming_soon'] == true || m['is_coming_soon'].toString() == '1',
        prices: ((m['prices'] as List?) ?? []).whereType<Map>().map((p) => PlanPrice.fromMap(Map<String, dynamic>.from(p))).toList()
          ..sort((a, b) => a.months.compareTo(b.months)),
        features: ((m['card_features'] as List?) ?? []).whereType<Map>().map((f) => PlanFeature.fromMap(Map<String, dynamic>.from(f))).toList(),
        raw: m,
      );
}

class PlanPrice {
  final String id;
  final int months;
  final bool active;
  final num price; // what the user pays
  final num original; // list price before trial discount
  final num? strike; // admin-configured strike price
  final num discount; // trial discount amount
  final bool hasTrialDiscount;
  final num? perMonth;
  final num annualSaving;
  final String freeMonthsText;
  final String discountText;
  final Map<String, dynamic> raw;

  const PlanPrice({
    required this.id,
    required this.months,
    required this.active,
    required this.price,
    required this.original,
    this.strike,
    this.discount = 0,
    this.hasTrialDiscount = false,
    this.perMonth,
    this.annualSaving = 0,
    this.freeMonthsText = '',
    this.discountText = '',
    this.raw = const {},
  });

  static num _n(dynamic v) => num.tryParse(v?.toString() ?? '') ?? 0;

  factory PlanPrice.fromMap(Map<String, dynamic> m) {
    final has = m['has_trial_discount'] == true;
    return PlanPrice(
      id: (m['id'] ?? '').toString(),
      months: int.tryParse((m['duration_months'] ?? 0).toString()) ?? 0,
      active: m['is_active'] == true || m['is_active'].toString() == '1',
      price: _n(has ? (m['discounted_price'] ?? m['price']) : m['price']),
      original: _n(m['original_price'] ?? m['price']),
      strike: m['strike_price'] == null ? null : _n(m['strike_price']),
      discount: has ? _n(m['discount_amount']) : 0,
      hasTrialDiscount: has,
      perMonth: m['per_month'] == null ? null : _n(m['per_month']),
      annualSaving: _n(m['annual_saving']),
      freeMonthsText: (m['free_months_text'] ?? '').toString(),
      discountText: (m['discount_text'] ?? '').toString(),
      raw: m,
    );
  }
}

class PlanFeature {
  final String label;
  final bool included;
  final String tooltip;
  const PlanFeature({required this.label, required this.included, this.tooltip = ''});
  factory PlanFeature.fromMap(Map<String, dynamic> m) => PlanFeature(
        label: (m['label'] ?? '').toString(),
        included: m['is_included'] == true || m['is_included'].toString() == '1',
        tooltip: (m['tooltip'] ?? '').toString(),
      );
}

String money(num n) => n % 1 == 0 ? _group(n.toInt()) : n.toStringAsFixed(0);

String _group(int n) {
  // Indian grouping: 1,23,456
  final s = n.abs().toString();
  if (s.length <= 3) return (n < 0 ? '-' : '') + s;
  final last3 = s.substring(s.length - 3);
  var rest = s.substring(0, s.length - 3);
  final parts = <String>[];
  while (rest.length > 2) {
    parts.insert(0, rest.substring(rest.length - 2));
    rest = rest.substring(0, rest.length - 2);
  }
  if (rest.isNotEmpty) parts.insert(0, rest);
  return (n < 0 ? '-' : '') + parts.join(',') + ',' + last3;
}

String durationLabel(int m) => m == 12 ? '1 year' : m == 1 ? '1 month' : '$m months';
String durationShort(int m) => m == 12 ? '1 yr' : '$m mo';
