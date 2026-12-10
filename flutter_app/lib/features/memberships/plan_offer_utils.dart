/// Helpers for plan-level offers (bonus days) — mirrors App\Support\PlanExpiry on the server.
class PlanOfferUtils {
  /// Bonus days a purchase made today receives for this plan (0 if none / outside window).
  /// Uses the server-computed `offer.active` flag when present.
  static int activeBonusDays(Map? plan) {
    final o = plan?['offer'];
    if (o is! Map) return 0;
    if (o['active'] != true) return 0;
    return int.tryParse('${o['bonus_days'] ?? 0}') ?? 0;
  }

  /// Short label, e.g. "+15 days free" or "Diwali Offer · +1 month free".
  static String? activeOfferText(Map? plan) {
    if (activeBonusDays(plan) <= 0) return null;
    final o = plan!['offer'] as Map;
    return (o['text'] ?? '+${o['bonus_days']} days free').toString();
  }

  /// Dropdown label for a plan: "1 Month - ₹1500 · 🎁 +15 days free".
  static String pickerLabel(Map p) {
    final base = '${p['title'] ?? 'Plan'} - ₹${p['amount'] ?? 0}';
    final t = activeOfferText(p);
    return t == null ? base : '$base · 🎁 $t';
  }
}
