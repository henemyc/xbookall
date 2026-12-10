// Layout guard for the paywall (Task 59 v2).
//
// Renders PaywallView with realistic fixtures on a 320 px wide phone (the
// smallest Android width in the wild) and a common 360 px one, in light and
// dark themes, and interacts with every control. Any RenderFlex overflow
// surfaces as a test failure, so run `flutter test test/paywall_layout_test.dart`
// before building an APK.
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:google_fonts/google_fonts.dart';
import 'package:gymxbook/core/theme/app_theme.dart';
import 'package:gymxbook/features/subscription/models/paywall_data.dart';
import 'package:gymxbook/features/subscription/widgets/paywall_view.dart';

Map<String, dynamic> _price(int id, int months, num price, {num? strike, bool trial = false, num discount = 0, String? free}) => {
      'id': id,
      'duration_months': months,
      'is_active': true,
      'price': trial ? price - discount : price,
      'original_price': price,
      'discounted_price': trial ? price - discount : price,
      'discount_amount': trial ? discount : 0,
      'has_trial_discount': trial,
      'strike_price': strike,
      'per_month': ((trial ? price - discount : price) / months).round(),
      'annual_saving': months >= 12 ? 1200 : 0,
      'free_months_text': free,
      'discount_text': months >= 12 ? 'Best value' : null,
    };

List<Map<String, dynamic>> _features(List<String> inc, List<String> exc) => [
      for (final l in inc) {'label': l, 'is_included': true},
      for (final l in exc) {'label': l, 'is_included': false},
    ];

Map<String, dynamic> _payload({bool trial = true, String phase = 'trial', bool longNames = false, bool paidExpired = false}) => {
      'tiers': [
        {
          'id': 1, 'code': 'bronze', 'name': longNames ? 'Bronze Starter Plan' : 'Bronze', 'badge_text': 'For gyms up to 100 members getting started',
          'prices': [_price(11, 1, 299), _price(12, 3, 849), _price(13, 6, 1599), _price(14, 12, 2988, trial: trial, discount: 896, free: '2 months free')],
          'card_features': _features(['Unlimited members', 'Fee reminders on WhatsApp', 'Attendance & QR check-in'], ['Member mobile app', 'Multi-branch']),
        },
        {
          'id': 2, 'code': 'silver', 'name': longNames ? 'Silver Growth Plan' : 'Silver', 'badge_text': 'Everything in Bronze plus the member app and automation',
          'prices': [_price(21, 1, 499), _price(22, 3, 1399), _price(23, 6, 2699), _price(24, 12, 4788, strike: 5988, trial: trial, discount: 1436, free: '2 months free')],
          'card_features': _features(['Unlimited members', 'Fee reminders on WhatsApp', 'Attendance & QR check-in', 'Member mobile app', 'Diet & workout plans'], ['Multi-branch']),
        },
        {
          'id': 3, 'code': 'gold', 'name': 'Gold', 'badge_text': 'Multi-branch chains with a dedicated account manager', 'is_coming_soon': false,
          'prices': [_price(31, 1, 999), _price(32, 12, 9588, free: '2 months free')],
          'card_features': _features(['Unlimited members', 'Fee reminders on WhatsApp', 'Attendance & QR check-in', 'Member mobile app', 'Diet & workout plans', 'Multi-branch'], []),
        },
      ],
      'current_tier': trial ? null : {'id': 2, 'name': 'Silver'},
      'days_left': paidExpired ? -9 : trial ? 5 : 23,
      'is_expired': paidExpired,
      'subscription_expire_date': '2026-10-01',
      'live_gyms': 1234,
      'default_duration_months': 12,
      'trial_offer': trial ? {'is_active': true, 'seconds_remaining': 2 * 86400 + 4 * 3600, 'percent': 30, 'discounts': {'bronze': 50, 'silver': 100, 'gold': 0}} : null,
      'support_phone': '9876543210',
      'trial': trial
          ? {
              'phase': phase,
              'kind': 'trial',
              'ledger': {'members': 1234, 'reminders_sent': 87, 'dues_pending': 1234567, 'expiring_7d': 12, 'hours_saved': 14.5},
            }
          : paidExpired
              ? {
                  'phase': 'readonly',
                  'kind': 'paid',
                  'ledger': {'members': 321, 'reminders_sent': 40, 'dues_pending': 45600, 'expiring_7d': 4, 'hours_saved': 3},
                }
              : null,
    };

Widget _host(Widget child, {required Size size, required bool dark}) => MediaQuery(
      data: MediaQueryData(size: size, devicePixelRatio: 2),
      child: MaterialApp(
        theme: AppTheme.light(),
        darkTheme: AppTheme.dark(),
        themeMode: dark ? ThemeMode.dark : ThemeMode.light,
        home: Scaffold(body: child),
      ),
    );

void main() {
  setUpAll(() => GoogleFonts.config.allowRuntimeFetching = false);

  const sizes = [Size(320, 640), Size(360, 780)];

  for (final size in sizes) {
    for (final dark in [false, true]) {
      for (final scenario in ['trial', 'readonly', 'paid', 'paidExpired', 'longNames']) {
        testWidgets('paywall fits ${size.width.toInt()}px ${dark ? 'dark' : 'light'} [$scenario]', (tester) async {
          tester.view.physicalSize = size * 2;
          tester.view.devicePixelRatio = 2;
          addTearDown(tester.view.reset);

          final data = PaywallData.fromMap(_payload(
            trial: scenario != 'paid' && scenario != 'paidExpired',
            phase: scenario == 'readonly' ? 'readonly' : 'trial',
            longNames: scenario == 'longNames',
            paidExpired: scenario == 'paidExpired',
          ));

          PlanTier? paidTier;
          PlanPrice? paidPrice;
          await tester.pumpWidget(_host(
            PaywallView(data: data, onPay: (t, p) { paidTier = t; paidPrice = p; }, onRemindLater: () {}),
            size: size,
            dark: dark,
          ));
          await tester.pumpAndSettle();

          // Swipe through every plan card; on each, tap every period.
          final pager = find.byType(PageView);
          for (var i = 0; i < 3; i++) {
            for (final label in ['Monthly', 'Quarterly', 'Half-yearly', 'Yearly']) {
              final ctl = find.text(label);
              if (ctl.evaluate().isNotEmpty) {
                await tester.tap(ctl.first, warnIfMissed: false);
                await tester.pumpAndSettle();
              }
            }
            if (i < 2 && pager.evaluate().isNotEmpty) {
              await tester.fling(pager, const Offset(-300, 0), 800);
              await tester.pumpAndSettle();
            }
          }
          // Scroll to the bottom so the WhatsApp card + trust line lay out.
          await tester.drag(find.byType(ListView).first, const Offset(0, -3000), warnIfMissed: false);
          await tester.pumpAndSettle();
          expect(find.text('Not sure which plan?'), findsOneWidget);

          // Pay bar wiring.
          final pay = find.textContaining(scenario == 'paid' || scenario == 'paidExpired' ? 'Renew now' : 'Pay securely');
          if (pay.evaluate().isNotEmpty) {
            await tester.tap(pay.first, warnIfMissed: false);
            await tester.pumpAndSettle();
            expect(paidTier, isNotNull);
            expect(paidPrice, isNotNull);
          }

          // Any overflow would have thrown by now.
          expect(tester.takeException(), isNull);
        });
      }
    }
  }

  test('money() uses Indian grouping', () {
    expect(money(299), '299');
    expect(money(4788), '4,788');
    expect(money(1234567), '12,34,567');
  });
}
