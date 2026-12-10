import 'dart:math' as math;

import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:gymxbook/core/theme/app_theme.dart';
import 'package:gymxbook/core/widgets/ui.dart';
import 'package:gymxbook/features/auth/screens/auth_landing_screen.dart';

class AuthOnboardingGate extends StatefulWidget {
  const AuthOnboardingGate({super.key});

  @override
  State<AuthOnboardingGate> createState() => _AuthOnboardingGateState();
}

/// Persisted answer to "Who are you?" on first launch.
/// owner → product onboarding + registration available; member/staff → login only.
class UserRoleChoice {
  static const key = 'user_role_choice_v1';
  static const owner = 'owner';
  static const member = 'member';
  static const staff = 'staff';

  static Future<String?> get() async => (await SharedPreferences.getInstance()).getString(key);
  static Future<void> set(String role) async => (await SharedPreferences.getInstance()).setString(key, role);
  static Future<void> clear() async => (await SharedPreferences.getInstance()).remove(key);
}

class _AuthOnboardingGateState extends State<AuthOnboardingGate> {
  // Bumped to v2 so the redesigned onboarding shows again for existing installs.
  static const _seenKey = 'has_seen_auth_onboarding_v2';
  final _controller = PageController();
  bool _checking = true;
  bool _showLanding = false;
  String? _role;
  int _page = 0;

  final _pages = const [
    _OnboardingPage(
      image: 'assets/images/onboarding_welcome.png',
      tag: null,
      title: 'Built for everyone\nat your gym',
      subtitle: 'One app that keeps gym owners, members, trainers and staff in perfect sync — every day.',
      audience: ['Gym Owners', 'Members', 'Trainers', 'Staff'],
      feature: null,
    ),
    _OnboardingPage(
      image: 'assets/images/onboarding_qr.png',
      tag: 'QR Attendance',
      title: 'Check-ins in\none scan',
      subtitle: 'Members scan the gym QR and attendance logs itself — with live in and out times.',
      audience: null,
      feature: 'Members scan · time auto-logged · no paper registers',
    ),
    _OnboardingPage(
      image: 'assets/images/onboarding_reminder.png',
      tag: 'Auto Reminders',
      title: 'Reminders that\nnever sleep',
      subtitle: 'Automatic WhatsApp reminders for renewals, expiring plans and due payments.',
      audience: null,
      feature: 'Renewals · expiring plans · payment nudges',
    ),
    _OnboardingPage(
      image: 'assets/images/onboarding_reports.png',
      tag: 'Detailed Reports',
      title: 'Know exactly how\nyour gym performs',
      subtitle: 'Revenue, expenses, attendance and growth — clear reports at a glance.',
      audience: null,
      feature: 'Revenue · expenses · attendance · growth',
    ),
  ];

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    final prefs = await SharedPreferences.getInstance();
    if (!mounted) return;
    final seen = prefs.getBool(_seenKey) ?? false;
    final role = prefs.getString(UserRoleChoice.key);
    setState(() {
      _checking = false;
      _role = role;
      // Members / staff never see the owner product tour.
      _showLanding = role != null && (role != UserRoleChoice.owner || seen);
    });
  }

  Future<void> _finish() async {
    final prefs = await SharedPreferences.getInstance();
    await prefs.setBool(_seenKey, true);
    if (mounted) setState(() => _showLanding = true);
  }

  Future<void> _pickRole(String role) async {
    await UserRoleChoice.set(role);
    final prefs = await SharedPreferences.getInstance();
    final seen = prefs.getBool(_seenKey) ?? false;
    if (!mounted) return;
    setState(() {
      _role = role;
      _page = 0;
      _showLanding = role != UserRoleChoice.owner || seen;
    });
  }

  Future<void> _changeRole() async {
    await UserRoleChoice.clear();
    if (mounted) setState(() { _role = null; _showLanding = false; _page = 0; });
  }

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    if (_checking) return Scaffold(body: Center(child: CircularProgressIndicator(color: AppTheme.brand)));
    if (_role == null) return _RoleSelectScreen(onPick: _pickRole);
    if (_showLanding) return AuthLandingScreen(role: _role!, onChangeRole: _changeRole);

    final t = context.tokens;
    final isLast = _page == _pages.length - 1;
    final page = _pages[_page];

    return Scaffold(
      backgroundColor: t.bg,
      body: Stack(children: [
        // Soft brand glows behind everything (matches the login screen).
        Positioned(top: -70, right: -50, child: _glow(230, AppTheme.brand.withOpacity(.28))),
        Positioned(bottom: -90, left: -60, child: _glow(240, AppTheme.brandDeep.withOpacity(.20))),
        SafeArea(
          child: Column(children: [
            // Top bar — brand mark + skip
            Padding(
              padding: const EdgeInsets.fromLTRB(20, 6, 12, 0),
              child: Row(children: [
                Container(
                  width: 30, height: 30,
                  padding: const EdgeInsets.all(4),
                  decoration: BoxDecoration(gradient: AppTheme.fireGradient, borderRadius: BorderRadius.circular(10)),
                  child: Image.asset('assets/images/gymxbook_foreground_logo.png', fit: BoxFit.contain),
                ),
                const SizedBox(width: 8),
                Text('GymXBook', style: GoogleFonts.spaceGrotesk(fontSize: 16, fontWeight: FontWeight.w800, color: t.text, letterSpacing: -.3)),
                const Spacer(),
                if (!isLast)
                  TextButton(onPressed: _finish, child: Text('Skip', style: context.typo.labelLarge?.copyWith(color: t.textSecondary))),
              ]),
            ),
            Expanded(
              child: PageView.builder(
                controller: _controller,
                itemCount: _pages.length,
                onPageChanged: (value) => setState(() => _page = value),
                itemBuilder: (_, index) => _pageView(index),
              ),
            ),
            // Progress indicator
            Row(
              mainAxisAlignment: MainAxisAlignment.center,
              children: List.generate(_pages.length, (index) {
                final active = index == _page;
                return AnimatedContainer(
                  duration: const Duration(milliseconds: 240),
                  curve: Curves.easeOutCubic,
                  margin: const EdgeInsets.symmetric(horizontal: 4),
                  width: active ? 26 : 8,
                  height: 8,
                  decoration: BoxDecoration(
                    gradient: active ? AppTheme.fireGradient : null,
                    color: active ? null : t.borderStrong,
                    borderRadius: BorderRadius.circular(10),
                  ),
                );
              }),
            ),
            const SizedBox(height: 22),
            Padding(
              padding: const EdgeInsets.fromLTRB(24, 0, 24, 26),
              child: FireButton(
                label: isLast ? 'Get Started' : 'Continue',
                icon: Icons.arrow_forward_rounded,
                onPressed: () {
                  if (isLast) {
                    _finish();
                  } else {
                    _controller.nextPage(duration: const Duration(milliseconds: 380), curve: Curves.easeOutCubic);
                  }
                },
              ),
            ),
          ]),
        ),
      ]),
    );
  }

  Widget _pageView(int index) {
    final page = _pages[index];
    return Padding(
      padding: const EdgeInsets.fromLTRB(24, 12, 24, 8),
      child: Column(children: [
        const Spacer(),
        // Illustration — floating gently
        _Reveal(delayMs: 40, offset: 26, child: _Floating(
          amplitude: 7,
          child: Container(
            clipBehavior: Clip.antiAlias,
            decoration: BoxDecoration(
              gradient: const LinearGradient(colors: [Color(0xFFFFF3E9), Color(0xFFFFE4CE)], begin: Alignment.topLeft, end: Alignment.bottomRight),
              borderRadius: BorderRadius.circular(30),
              border: Border.all(color: AppTheme.brand.withOpacity(.12)),
              boxShadow: [BoxShadow(color: AppTheme.brand.withOpacity(.16), blurRadius: 28, offset: const Offset(0, 14), spreadRadius: -8)],
            ),
            child: AspectRatio(
              aspectRatio: 1.55,
              child: Padding(
                padding: const EdgeInsets.all(10),
                child: Image.asset(page.image, fit: BoxFit.contain),
              ),
            ),
          ),
        )),
        const SizedBox(height: 26),
        // Feature tag
        if (page.tag != null) ...[
          _Reveal(delayMs: 120, child: Container(
            padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 7),
            decoration: BoxDecoration(color: AppTheme.brand.withOpacity(.12), borderRadius: BorderRadius.circular(30), border: Border.all(color: AppTheme.brand.withOpacity(.25))),
            child: Text(page.tag!.toUpperCase(), style: context.typo.labelSmall?.copyWith(color: AppTheme.brandDeep, fontWeight: FontWeight.w800, letterSpacing: 1.4, fontSize: 10)),
          )),
          const SizedBox(height: 14),
        ],
        // Animated title (word-by-word)
        _AnimatedWords(
          text: page.title,
          style: GoogleFonts.spaceGrotesk(fontSize: 30, height: 1.08, fontWeight: FontWeight.w700, letterSpacing: -1.1, color: context.tokens.text),
        ),
        const SizedBox(height: 14),
        // Subtitle
        _Reveal(delayMs: 380, child: Text(page.subtitle, textAlign: TextAlign.center, style: context.typo.bodyLarge?.copyWith(color: context.tokens.textSecondary, height: 1.55))),
        const SizedBox(height: 22),
        // Audience chips (page 1) or feature line (pages 2-4)
        _Reveal(
          delayMs: 520,
          child: page.audience != null
              ? Wrap(alignment: WrapAlignment.center, spacing: 8, runSpacing: 8, children: [
                  for (final entry in page.audience!.asMap().entries) _audienceChip(entry.value, entry.key),
                ])
              : Container(
                  padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 11),
                  decoration: BoxDecoration(color: context.tokens.surfaceAlt, borderRadius: BorderRadius.circular(16), border: Border.all(color: context.tokens.border)),
                  child: Row(mainAxisSize: MainAxisSize.min, mainAxisAlignment: MainAxisAlignment.center, children: [
                    Icon(Icons.check_circle_rounded, size: 16, color: AppTheme.success),
                    const SizedBox(width: 8),
                    Flexible(child: Text(page.feature ?? '', style: context.typo.bodySmall?.copyWith(color: context.tokens.textSecondary, fontWeight: FontWeight.w600))),
                  ]),
                ),
        ),
        const Spacer(),
      ]),
    );
  }

  Widget _audienceChip(String label, int index) {
    const icons = [Icons.storefront_rounded, Icons.group_rounded, Icons.fitness_center_rounded, Icons.support_agent_rounded];
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 13, vertical: 9),
      decoration: BoxDecoration(color: context.tokens.surface, borderRadius: BorderRadius.circular(30), border: Border.all(color: context.tokens.border), boxShadow: context.subtleShadow),
      child: Row(mainAxisSize: MainAxisSize.min, children: [
        Icon(icons[index % icons.length], size: 15, color: AppTheme.brand),
        const SizedBox(width: 7),
        Text(label, style: context.typo.labelMedium?.copyWith(color: context.tokens.text, fontWeight: FontWeight.w600)),
      ]),
    );
  }

  Widget _glow(double size, Color color) => Container(width: size, height: size, decoration: BoxDecoration(shape: BoxShape.circle, gradient: RadialGradient(colors: [color, color.withOpacity(0)])));
}

/// Fade + slide-up reveal with a real delay (used to stagger elements).
class _Reveal extends StatelessWidget {
  final Widget child;
  final int delayMs;
  final double offset;
  const _Reveal({required this.child, this.delayMs = 0, this.offset = 20});

  @override
  Widget build(BuildContext context) {
    final total = 420 + delayMs;
    final start = (delayMs / total).clamp(0.0, 0.9).toDouble();
    return TweenAnimationBuilder<double>(
      tween: Tween(begin: 0, end: 1),
      duration: Duration(milliseconds: total),
      curve: Interval(start, 1.0, curve: Curves.easeOutCubic),
      builder: (context, v, child) => Opacity(opacity: v.clamp(0, 1).toDouble(), child: Transform.translate(offset: Offset(0, offset * (1 - v)), child: child)),
      child: child,
    );
  }
}

/// Word-by-word staggered reveal for titles.
class _AnimatedWords extends StatefulWidget {
  final String text;
  final TextStyle style;
  const _AnimatedWords({required this.text, required this.style});

  @override
  State<_AnimatedWords> createState() => _AnimatedWordsState();
}

class _AnimatedWordsState extends State<_AnimatedWords> with SingleTickerProviderStateMixin {
  late final AnimationController _c = AnimationController(vsync: this, duration: const Duration(milliseconds: 950))..forward();

  @override
  void dispose() {
    _c.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final lines = widget.text.split('\n');
    var index = 0;
    return Column(
      children: lines.map((line) {
        final words = line.split(' ');
        return Wrap(
          alignment: WrapAlignment.center,
          children: words.map((w) {
            final i = index++;
            final start = (i * 0.085).clamp(0.0, 0.72).toDouble();
            final end = (start + 0.26).clamp(0.0, 1.0).toDouble();
            final anim = CurvedAnimation(parent: _c, curve: Interval(start, end, curve: Curves.easeOutCubic));
            return AnimatedBuilder(
              animation: anim,
              builder: (context, child) => Opacity(
                opacity: anim.value,
                child: Transform.translate(offset: Offset(0, 16 * (1 - anim.value)), child: child),
              ),
              child: Padding(padding: const EdgeInsets.only(right: 7), child: Text(w, style: widget.style)),
            );
          }).toList(),
        );
      }).toList(),
    );
  }
}

/// Gentle up-and-down float for the illustration (keeps the screen alive).
class _Floating extends StatefulWidget {
  final Widget child;
  final double amplitude;
  const _Floating({required this.child, this.amplitude = 6});

  @override
  State<_Floating> createState() => _FloatingState();
}

class _FloatingState extends State<_Floating> with SingleTickerProviderStateMixin {
  late final AnimationController _c = AnimationController(vsync: this, duration: const Duration(milliseconds: 2600))..repeat(reverse: true);

  @override
  void dispose() {
    _c.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return AnimatedBuilder(
      animation: _c,
      builder: (context, child) => Transform.translate(offset: Offset(0, math.sin(_c.value * math.pi) * widget.amplitude), child: child),
      child: widget.child,
    );
  }
}

class _OnboardingPage {
  final String image;
  final String? tag;
  final String title;
  final String subtitle;
  final List<String>? audience;
  final String? feature;
  const _OnboardingPage({
    required this.image,
    this.tag,
    required this.title,
    required this.subtitle,
    this.audience,
    this.feature,
  });
}

// ─────────────────────────────────────────────────────────────────────────────
//  First launch: "Who are you?"  — owner / member / staff
// ─────────────────────────────────────────────────────────────────────────────
class _RoleSelectScreen extends StatefulWidget {
  final ValueChanged<String> onPick;
  const _RoleSelectScreen({required this.onPick});

  @override
  State<_RoleSelectScreen> createState() => _RoleSelectScreenState();
}

class _RoleSelectScreenState extends State<_RoleSelectScreen> {
  String? _selected;
  bool _busy = false;

  static const _roles = [
    (UserRoleChoice.owner, 'Gym Owner', 'I run a gym and want to manage members, payments and attendance.', Icons.storefront_rounded, Color(0xFFFF6B2C)),
    (UserRoleChoice.member, 'Gym Member', 'I work out at a gym that uses GymXBook — attendance, plans and progress.', Icons.fitness_center_rounded, Color(0xFF3B82F6)),
    (UserRoleChoice.staff, 'Gym Staff / Trainer', 'I work at a gym and manage members or sessions on the owner\'s behalf.', Icons.badge_rounded, Color(0xFF8B5CF6)),
  ];

  @override
  Widget build(BuildContext context) {
    final t = context.tokens;
    return Scaffold(
      backgroundColor: t.bg,
      body: Stack(children: [
        Positioned(top: -70, right: -50, child: _glow(230, AppTheme.brand.withOpacity(.22))),
        Positioned(bottom: -90, left: -60, child: _glow(240, AppTheme.brandDeep.withOpacity(.16))),
        SafeArea(
          child: Padding(
            padding: const EdgeInsets.fromLTRB(24, 18, 24, 20),
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Row(children: [
                Container(width: 46, height: 46, padding: const EdgeInsets.all(7), decoration: BoxDecoration(gradient: AppTheme.fireGradient, borderRadius: BorderRadius.circular(15)), child: Image.asset('assets/images/gymxbook_foreground_logo.png')),
                const SizedBox(width: 10),
                Text('GymXBook', style: GoogleFonts.spaceGrotesk(color: t.text, fontWeight: FontWeight.w700, fontSize: 21, letterSpacing: -.5)),
              ]),
              const SizedBox(height: 36),
              _Reveal(delayMs: 40, child: Text('Welcome!\nTell us who you are', style: GoogleFonts.spaceGrotesk(color: t.text, fontSize: 30, height: 1.05, fontWeight: FontWeight.w700, letterSpacing: -1.1))),
              const SizedBox(height: 8),
              _Reveal(delayMs: 100, child: Text('We\'ll set up the app for the way you use the gym.', style: GoogleFonts.poppins(color: t.textSecondary, fontSize: 13.5, height: 1.5))),
              const SizedBox(height: 26),
              ...List.generate(_roles.length, (i) {
                final r = _roles[i];
                final sel = _selected == r.$1;
                return _Reveal(
                  delayMs: 160 + i * 70,
                  offset: 18,
                  child: Padding(
                    padding: const EdgeInsets.only(bottom: 12),
                    child: Pressable(
                      radius: 20,
                      onTap: () => setState(() => _selected = r.$1),
                      child: AnimatedContainer(
                        duration: const Duration(milliseconds: 180),
                        padding: const EdgeInsets.all(16),
                        decoration: BoxDecoration(
                          color: sel ? r.$5.withOpacity(.08) : t.surface,
                          borderRadius: BorderRadius.circular(20),
                          border: Border.all(color: sel ? r.$5 : t.border, width: sel ? 1.6 : 1),
                          boxShadow: sel ? [BoxShadow(color: r.$5.withOpacity(.18), blurRadius: 18, offset: const Offset(0, 8), spreadRadius: -6)] : context.subtleShadow,
                        ),
                        child: Row(children: [
                          Container(
                            width: 50, height: 50,
                            decoration: BoxDecoration(color: r.$5.withOpacity(.12), borderRadius: BorderRadius.circular(16)),
                            child: Icon(r.$4, color: r.$5, size: 26),
                          ),
                          const SizedBox(width: 14),
                          Expanded(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                            Text(r.$2, style: GoogleFonts.poppins(color: t.text, fontSize: 15.5, fontWeight: FontWeight.w700)),
                            const SizedBox(height: 3),
                            Text(r.$3, style: GoogleFonts.poppins(color: t.textSecondary, fontSize: 12, height: 1.4)),
                          ])),
                          const SizedBox(width: 8),
                          AnimatedContainer(
                            duration: const Duration(milliseconds: 180),
                            width: 24, height: 24,
                            decoration: BoxDecoration(shape: BoxShape.circle, color: sel ? r.$5 : Colors.transparent, border: Border.all(color: sel ? r.$5 : t.borderStrong, width: 1.6)),
                            child: sel ? const Icon(Icons.check_rounded, size: 15, color: Colors.white) : null,
                          ),
                        ]),
                      ),
                    ),
                  ),
                );
              }),
              const Spacer(),
              FireButton(
                label: 'Continue',
                icon: Icons.arrow_forward_rounded,
                loading: _busy,
                onPressed: _selected == null || _busy ? null : () { setState(() => _busy = true); widget.onPick(_selected!); },
              ),
              const SizedBox(height: 10),
              Center(child: Text('You can change this later from the login screen.', style: GoogleFonts.poppins(color: t.textTertiary, fontSize: 11))),
            ]),
          ),
        ),
      ]),
    );
  }

  Widget _glow(double size, Color color) => Container(width: size, height: size, decoration: BoxDecoration(shape: BoxShape.circle, gradient: RadialGradient(colors: [color, color.withOpacity(0)])));
}
