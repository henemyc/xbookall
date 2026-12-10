import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:google_fonts/google_fonts.dart';
import 'package:url_launcher/url_launcher.dart';
import 'package:gymxbook/core/widgets/ui.dart';
import 'package:gymxbook/features/auth/providers/auth_provider.dart';
import '../models/paywall_data.dart';
import 'tier_emblem.dart';

/// Opens the checkout sheet. Resolves `true` when a payment was verified.
Future<bool?> showCheckoutSheet(BuildContext context, {required PaywallData data, required PlanTier tier, required PlanPrice price}) {
  return showModalBottomSheet<bool>(
    context: context,
    isScrollControlled: true,
    backgroundColor: Colors.transparent,
    builder: (_) => _CheckoutSheet(data: data, tier: tier, price: price),
  );
}

class _CheckoutSheet extends ConsumerStatefulWidget {
  final PaywallData data;
  final PlanTier tier;
  final PlanPrice price;
  const _CheckoutSheet({required this.data, required this.tier, required this.price});
  @override
  ConsumerState<_CheckoutSheet> createState() => _CheckoutSheetState();
}

class _CheckoutSheetState extends ConsumerState<_CheckoutSheet> {
  bool processing = false;
  bool waiting = false;
  String? orderId;
  Timer? pollTimer;

  @override
  void dispose() { pollTimer?.cancel(); super.dispose(); }

  PlanTier get tier => widget.tier;
  PlanPrice get price => widget.price;
  Color get color => TierEmblem.colorFor(tier.code);
  bool get isCurrent => tier.id == widget.data.currentTierId;

  // ── Payment (same flow as before: link → browser → poll verify) ──
  Future<void> _checkout() async {
    if (processing || waiting) return;
    setState(() => processing = true);
    try {
      final res = await ref.read(apiClientProvider).createSubscriptionPaymentLink(
        tierId: int.tryParse(tier.id),
        tierPriceId: int.tryParse(price.id),
        type: isCurrent ? 'renew' : 'upgrade',
      );
      final link = res['payment_link']?.toString();
      final oid = res['order_id']?.toString();
      if (link == null || link.isEmpty || oid == null || oid.isEmpty) {
        if (mounted) Toast.error(context, (res['error'] ?? res['message'] ?? 'Could not create payment link').toString());
        return;
      }
      orderId = oid;
      final opened = await launchUrl(Uri.parse(link), mode: LaunchMode.externalApplication);
      if (!opened) {
        if (mounted) Toast.error(context, 'Could not open payment page');
        return;
      }
      if (!mounted) return;
      setState(() { waiting = true; processing = false; });
      pollTimer?.cancel();
      pollTimer = Timer.periodic(const Duration(seconds: 5), (_) => _checkNow(silent: true));
    } catch (e) {
      if (mounted) Toast.error(context, _friendly(e));
    } finally {
      if (mounted && !waiting) setState(() => processing = false);
    }
  }

  Future<void> _checkNow({bool silent = false}) async {
    if (orderId == null) return;
    try {
      final res = await ref.read(apiClientProvider).verifySubscriptionPayment(orderId: orderId!);
      final status = (res['status'] ?? '').toString().toUpperCase();
      if (status == 'PAID' || res['new_expiry'] != null) {
        pollTimer?.cancel();
        if (!mounted) return;
        await ref.read(authProvider.notifier).checkAuth();
        if (!mounted) return;
        Toast.success(context, 'Subscription activated successfully');
        Navigator.pop(context, true);
      } else if (['FAILED', 'CANCELLED', 'EXPIRED', 'USER_DROPPED'].contains(status)) {
        pollTimer?.cancel();
        if (mounted) setState(() => waiting = false);
        if (mounted) Toast.error(context, 'Payment ${status.toLowerCase()}');
      } else if (!silent && mounted) {
        Toast.info(context, 'Payment is still pending');
      }
    } catch (e) {
      if (!silent && mounted) Toast.error(context, _friendly(e));
    }
  }

  String _friendly(dynamic e) {
    try {
      final data = (e as dynamic).response?.data;
      if (data is Map) return (data['error'] ?? data['message'] ?? 'Payment failed').toString();
    } catch (_) {}
    return e.toString().contains('connection') ? 'No internet connection' : 'Payment failed. Please try again.';
  }

  // ── UI ────────────────────────────────────────────────────────────────
  @override
  Widget build(BuildContext context) {
    final tk = context.tokens;
    return Container(
      decoration: BoxDecoration(color: tk.surface, borderRadius: const BorderRadius.vertical(top: Radius.circular(28))),
      padding: EdgeInsets.fromLTRB(20, 10, 20, 16 + MediaQuery.of(context).padding.bottom),
      child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.start, children: [
        const Center(child: SheetHandle()),
        const SizedBox(height: 14),
        waiting ? _waitingBody() : _summaryBody(),
      ]),
    );
  }

  Widget _summaryBody() {
    final tk = context.tokens;
    final pct = widget.data.offerPercent;
    final strike = price.strike ?? 0;
    return Column(crossAxisAlignment: CrossAxisAlignment.start, mainAxisSize: MainAxisSize.min, children: [
      Row(children: [
        TierEmblem(code: tier.code, size: 44),
        const SizedBox(width: 12),
        Expanded(
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text('${tier.name} · ${durationLabel(price.months)}', maxLines: 1, overflow: TextOverflow.ellipsis, style: GoogleFonts.spaceGrotesk(fontSize: 18, fontWeight: FontWeight.w900, color: tk.text)),
            Text(isCurrent ? 'Renewal — adds to your current expiry' : 'Activates instantly after payment', maxLines: 1, overflow: TextOverflow.ellipsis, style: GoogleFonts.poppins(fontSize: 11.5, color: tk.textSecondary)),
          ]),
        ),
      ]),
      const SizedBox(height: 18),
      _line('Plan price', '₹${money(price.original)}', note: strike > price.original ? 'Regular ₹${money(strike)}' : (price.months >= 12 && price.annualSaving > 0 ? 'vs ₹${money(price.original + price.annualSaving)} month-by-month' : null)),
      if (price.discount > 0)
        _line(price.months >= 12 && pct != null ? 'Trial offer · $pct% off' : 'Trial offer', '− ₹${money(price.discount)}', vColor: AppTheme.success, note: 'One-time only'),
      Divider(height: 20, color: tk.border),
      _line('Total to pay', '₹${money(price.price)}', bold: true, note: 'Incl. all taxes · GST invoice emailed'),
      const SizedBox(height: 16),
      Pressable(
        radius: 16,
        onTap: processing ? () {} : _checkout,
        child: Container(
          height: 54,
          alignment: Alignment.center,
          decoration: BoxDecoration(
            gradient: LinearGradient(colors: [color, color.withOpacity(.85)]),
            borderRadius: BorderRadius.circular(16),
            boxShadow: [BoxShadow(color: color.withOpacity(.32), blurRadius: 16, offset: const Offset(0, 8))],
          ),
          child: processing
              ? const SizedBox(width: 22, height: 22, child: CircularProgressIndicator(strokeWidth: 2.4, color: Colors.white))
              : Row(mainAxisSize: MainAxisSize.min, children: [
                  const Icon(Icons.lock_rounded, size: 16, color: Colors.white),
                  const SizedBox(width: 8),
                  Text('Pay ₹${money(price.price)} securely', style: GoogleFonts.poppins(fontSize: 15, fontWeight: FontWeight.w800, color: Colors.white)),
                ]),
        ),
      ),
      const SizedBox(height: 10),
      Center(child: Text('UPI · Cards · Net banking · opens in your browser', style: GoogleFonts.poppins(fontSize: 11, color: tk.textTertiary))),
    ]);
  }

  Widget _waitingBody() {
    return Column(mainAxisSize: MainAxisSize.min, children: [
      IconBadge(Icons.payment_rounded, color: AppTheme.brand, size: 64, iconSize: 30),
      const SizedBox(height: 14),
      Text('Waiting for payment', style: GoogleFonts.spaceGrotesk(fontSize: 20, fontWeight: FontWeight.w800)),
      const SizedBox(height: 6),
      Text('Complete it in your browser — we verify automatically.', textAlign: TextAlign.center, style: context.typo.bodySmall?.copyWith(color: context.tokens.textTertiary, height: 1.4)),
      const SizedBox(height: 16),
      FireButton(label: 'I have paid — check now', icon: Icons.refresh_rounded, onPressed: () => _checkNow()),
      TextButton(onPressed: () { pollTimer?.cancel(); setState(() => waiting = false); }, child: const Text('Cancel')),
    ]);
  }

  Widget _line(String k, String v, {Color? vColor, bool bold = false, String? note}) {
    final tk = context.tokens;
    return Padding(
      padding: const EdgeInsets.only(bottom: 8),
      child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Expanded(
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text(k, style: GoogleFonts.poppins(fontSize: 13, fontWeight: bold ? FontWeight.w800 : FontWeight.w500, color: bold ? tk.text : tk.textSecondary)),
            if (note != null) Text(note, maxLines: 1, overflow: TextOverflow.ellipsis, style: GoogleFonts.poppins(fontSize: 11, color: tk.textTertiary)),
          ]),
        ),
        const SizedBox(width: 12),
        Text(v, style: GoogleFonts.spaceGrotesk(fontSize: bold ? 20 : 14, fontWeight: FontWeight.w800, color: vColor ?? tk.text)),
      ]),
    );
  }
}
