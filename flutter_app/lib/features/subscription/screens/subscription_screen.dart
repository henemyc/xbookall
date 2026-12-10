import 'package:flutter/foundation.dart' show defaultTargetPlatform, TargetPlatform;
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:gymxbook/core/widgets/ui.dart';
import 'package:gymxbook/features/auth/providers/auth_provider.dart';
import '../models/paywall_data.dart';
import '../widgets/paywall_view.dart';
import '../widgets/checkout_sheet.dart';

/// Subscription screen = data loading shell around [PaywallView].
/// Android: full single-screen paywall + checkout sheet.
/// iOS: status only (App Store rules forbid an external purchase path).
class SubscriptionScreen extends ConsumerStatefulWidget {
  const SubscriptionScreen({super.key});
  @override
  ConsumerState<SubscriptionScreen> createState() => _SubscriptionScreenState();
}

class _SubscriptionScreenState extends ConsumerState<SubscriptionScreen> {
  PaywallData? data;
  bool loading = true;
  String? error;

  bool get _isIOS => defaultTargetPlatform == TargetPlatform.iOS;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() { loading = true; error = null; });
    try {
      final res = await ref.read(apiClientProvider).getSubscriptionPlans();
      if (mounted) setState(() { data = PaywallData.fromMap(res); loading = false; });
    } catch (e) {
      if (mounted) setState(() { error = e.toString(); loading = false; });
    }
  }

  Future<void> _pay(PlanTier tier, PlanPrice price) async {
    final paid = await showCheckoutSheet(context, data: data!, tier: tier, price: price);
    if (paid == true && mounted) {
      await ref.read(authProvider.notifier).checkAuth();
      if (mounted) Navigator.pop(context, true);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Subscription')),
      body: loading
          ? const _Skeleton()
          : error != null
              ? ErrorRetry(message: 'Could not load subscription.', onRetry: _load)
              : _isIOS
                  ? _iosBody()
                  : RefreshIndicator(
                      color: AppTheme.brand,
                      onRefresh: _load,
                      child: PaywallView(
                        key: ValueKey(data.hashCode),
                        data: data!,
                        onPay: _pay,
                        onRemindLater: () {
                          Toast.info(context, 'Okay — we’ll remind you before your trial ends.');
                          Navigator.maybePop(context);
                        },
                      ),
                    ),
    );
  }

  /// iOS: status hero + explanation only.
  Widget _iosBody() {
    return ListView(padding: const EdgeInsets.fromLTRB(16, 12, 16, 40), children: [
      PaywallHero(data: data!),
      const SizedBox(height: 14),
      SurfaceCard(
        padding: const EdgeInsets.all(16),
        radius: 18,
        child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
          const IconBadge(Icons.info_outline_rounded, color: AppTheme.info),
          const SizedBox(width: 12),
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text('Plan management', style: context.typo.titleSmall?.copyWith(fontWeight: FontWeight.w800)),
              const SizedBox(height: 4),
              Text(
                'Your GymXBook plan and billing are managed from the GymXBook web panel. '
                'This app shows your current plan status only. For any help, contact support.',
                style: context.typo.bodySmall?.copyWith(color: context.tokens.textSecondary, height: 1.45),
              ),
            ]),
          ),
        ]),
      ),
    ]);
  }
}

class _Skeleton extends StatelessWidget {
  const _Skeleton();
  @override
  Widget build(BuildContext context) {
    return ListView(padding: const EdgeInsets.fromLTRB(16, 12, 16, 40), children: const [
      ShimmerBox(height: 140, radius: 24),
      SizedBox(height: 20),
      ShimmerBox(height: 54, radius: 16),
      SizedBox(height: 12),
      ShimmerBox(height: 360, radius: 22),
    ]);
  }
}
