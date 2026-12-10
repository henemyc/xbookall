import 'dart:async';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'dart:io' show Platform;
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:android_play_install_referrer/android_play_install_referrer.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:google_fonts/google_fonts.dart';
import 'package:url_launcher/url_launcher.dart';
import 'package:gymxbook/core/widgets/ui.dart';
import 'package:gymxbook/features/auth/providers/auth_provider.dart';
import 'package:gymxbook/features/auth/widgets/auth_flow_scaffold.dart';

/// Gym-owner business registration — full-screen stepped flow matching login:
///   0 gym name → 1 phone → 2 OTP → 3 owner details → 4 how did you hear + referral
class RegisterScreen extends ConsumerStatefulWidget {
  const RegisterScreen({super.key});

  @override
  ConsumerState<RegisterScreen> createState() => _RegisterScreenState();
}

enum _Step { gym, phone, otp, owner, source }

class _RegisterScreenState extends ConsumerState<RegisterScreen> {
  static const termsUrl = 'https://gymxbook.com/terms';
  static const privacyUrl = 'https://gymxbook.com/privacy';

  final _gymCtrl = TextEditingController();
  final _phoneCtrl = TextEditingController();
  final _otpCtrl = TextEditingController();
  final _nameCtrl = TextEditingController();
  final _addressCtrl = TextEditingController();
  final _cityCtrl = TextEditingController();
  final _passwordCtrl = TextEditingController();
  final _sourceDetailCtrl = TextEditingController();
  final _refCtrl = TextEditingController();
  final _gymFocus = FocusNode();
  final _phoneFocus = FocusNode();
  final _otpFocus = FocusNode();
  final _nameFocus = FocusNode();

  // Referral code live validation: null = untouched, true/false = result
  bool? _refValid;
  String? _refMsg;
  bool _refChecking = false;
  Timer? _refDebounce;

  _Step _step = _Step.gym;
  bool _verified = false;
  String _verifiedPhone = ''; // phone that was OTP-verified (re-verify if changed)
  bool _busy = false; // send / verify in flight
  bool _obscure = true;
  int _cooldown = 0;
  Timer? _timer;
  String? _source;

  static const _sources = [
    ('google_search', 'Google Search', Icons.travel_explore_rounded),
    ('play_store', 'Google Play Store', Icons.play_circle_outline_rounded),
    ('social_media', 'Instagram / Facebook', Icons.share_rounded),
    ('youtube', 'YouTube', Icons.ondemand_video_rounded),
    ('chatgpt_ai', 'ChatGPT / AI', Icons.auto_awesome_rounded),
    ('referral', 'Friend / Gym Owner Referral', Icons.people_alt_rounded),
    ('sales_team', 'GymXBook Team / Sales Person', Icons.support_agent_rounded),
    ('other', 'Other', Icons.more_horiz_rounded),
  ];

  static final _codePattern = RegExp(r'\b(GXB[A-Z0-9]{4,9})\b', caseSensitive: false);
  String? _refAutoSource; // 'install' | 'clipboard' — for the helper text

  @override
  void initState() {
    super.initState();
    _autoFillReferral();
  }

  /// Zero-typing referral: 1) Play Install Referrer (`ref=CODE` from the invite link),
  /// 2) clipboard (landing page copies the code). Never overrides something the user typed.
  Future<void> _autoFillReferral() async {
    String? code;
    String? source;
    try {
      if (Platform.isAndroid) {
        final prefs = await SharedPreferences.getInstance();
        code = prefs.getString('install_ref_code');
        if (code == null) {
          final details = await AndroidPlayInstallReferrer.installReferrer;
          final m = RegExp(r'(?:^|&)ref=([A-Za-z0-9]+)').firstMatch(details.installReferrer ?? '');
          if (m != null) {
            code = m.group(1)!.toUpperCase();
            await prefs.setString('install_ref_code', code); // referrer is only readable reliably once
          }
        }
        if (code != null) source = 'install';
      }
    } catch (_) {}
    if (code == null) {
      try {
        final clip = await Clipboard.getData(Clipboard.kTextPlain);
        final m = _codePattern.firstMatch(clip?.text ?? '');
        if (m != null) { code = m.group(1)!.toUpperCase(); source = 'clipboard'; }
      } catch (_) {}
    }
    if (!mounted || code == null || _refCtrl.text.trim().isNotEmpty) return;
    setState(() {
      _refCtrl.text = code!;
      _refAutoSource = source;
      _source ??= 'referral';
    });
    _onRefChanged(code);
  }

  @override
  void dispose() {
    _timer?.cancel();
    _refDebounce?.cancel();
    for (final c in [_gymCtrl, _phoneCtrl, _otpCtrl, _nameCtrl, _addressCtrl, _cityCtrl, _passwordCtrl, _sourceDetailCtrl, _refCtrl]) { c.dispose(); }
    for (final f in [_gymFocus, _phoneFocus, _otpFocus, _nameFocus]) { f.dispose(); }
    super.dispose();
  }

  // ── helpers ────────────────────────────────────────────────────────────
  String get _phone => _phoneCtrl.text.replaceAll(RegExp(r'[^0-9]'), '');
  bool get _phoneValid => RegExp(r'^[6-9]\d{9}$').hasMatch(_phone);
  bool get _phoneIsVerified => _verified && _verifiedPhone == _phone;

  void _focusLater(FocusNode n) => WidgetsBinding.instance.addPostFrameCallback((_) { if (mounted) n.requestFocus(); });

  void _goTo(_Step s) {
    setState(() => _step = s);
    switch (s) {
      case _Step.gym: _focusLater(_gymFocus); break;
      case _Step.phone: _focusLater(_phoneFocus); break;
      case _Step.otp: _focusLater(_otpFocus); break;
      case _Step.owner: _focusLater(_nameFocus); break;
      case _Step.source: break;
    }
  }

  void _startCooldown() {
    _timer?.cancel();
    setState(() => _cooldown = 60);
    _timer = Timer.periodic(const Duration(seconds: 1), (t) {
      if (!mounted) { t.cancel(); return; }
      if (_cooldown <= 1) { t.cancel(); setState(() => _cooldown = 0); } else { setState(() => _cooldown--); }
    });
  }

  String _apiError(Object error, String fallback) {
    try {
      final data = (error as dynamic).response?.data;
      if (data is Map) return (data['error'] ?? data['message'] ?? fallback).toString();
    } catch (_) {}
    return fallback;
  }

  Future<void> _openUrl(String url) async {
    try { await launchUrl(Uri.parse(url), mode: LaunchMode.externalApplication); } catch (_) {}
  }

  // ── actions ────────────────────────────────────────────────────────────
  void _continueGym() {
    if (_gymCtrl.text.trim().isEmpty) { Toast.error(context, 'Gym name is required'); return; }
    _goTo(_Step.phone);
  }

  Future<void> _sendOtp() async {
    if (!_phoneValid) { Toast.error(context, 'Enter a valid 10-digit phone number'); return; }
    if (_phoneIsVerified) { _goTo(_Step.owner); return; }
    setState(() => _busy = true);
    try {
      await ref.read(authProvider.notifier).sendOtp(_phone);
      if (!mounted) return;
      _otpCtrl.clear();
      setState(() => _busy = false);
      _startCooldown();
      if (_step != _Step.otp) _goTo(_Step.otp);
      Toast.success(context, 'OTP sent on WhatsApp');
    } catch (e) {
      if (!mounted) return;
      setState(() => _busy = false);
      Toast.error(context, _apiError(e, 'Could not send OTP'));
    }
  }

  /// Advances ONLY when the server confirms the code. (Fix: previously a stale
  /// "already verified" response could let a wrong code through, and the error
  /// only surfaced at the final "Create account" step.)
  Future<void> _verifyOtp() async {
    final otp = _otpCtrl.text.trim();
    if (!RegExp(r'^\d{6}$').hasMatch(otp)) { Toast.error(context, 'Enter the 6-digit OTP'); return; }
    setState(() => _busy = true);
    try {
      final res = await ref.read(authProvider.notifier).verifyOtp(_phone, otp);
      if (!mounted) return;
      // Non-2xx already throws (Dio); this guards a 200 with success:false.
      if (res['success'] == false) throw Exception(res['error'] ?? 'Invalid OTP');
      setState(() { _busy = false; _verified = true; _verifiedPhone = _phone; });
      Toast.success(context, 'Phone verified');
      _goTo(_Step.owner);
    } catch (e) {
      if (!mounted) return;
      setState(() => _busy = false);
      _otpCtrl.clear();
      _focusLater(_otpFocus);
      Toast.error(context, _apiError(e, 'Invalid OTP. Please try again.'));
    }
  }

  void _continueOwner() {
    if (_nameCtrl.text.trim().isEmpty) { Toast.error(context, 'Your name is required'); return; }
    if (_passwordCtrl.text.trim().length < 6) { Toast.error(context, 'Password must be at least 6 characters'); return; }
    _goTo(_Step.source);
  }

  void _onRefChanged(String v) {
    _refDebounce?.cancel();
    final code = v.trim().toUpperCase();
    if (code.isEmpty) { setState(() { _refValid = null; _refMsg = null; _refChecking = false; }); return; }
    if (code.length < 6) { setState(() { _refValid = null; _refMsg = null; }); return; }
    setState(() => _refChecking = true);
    _refDebounce = Timer(const Duration(milliseconds: 500), () async {
      try {
        final r = await ref.read(apiClientProvider).validateReferralCode(code, phone: _phone);
        if (!mounted || _refCtrl.text.trim().toUpperCase() != code) return;
        final who = (r['referrer_name'] ?? '').toString();
        final bonus = r['bonus_days'];
        setState(() {
          _refValid = true;
          final auto = _refAutoSource == 'install' ? ' (applied from your invite link)' : _refAutoSource == 'clipboard' ? ' (pasted for you)' : '';
          _refMsg = who.isNotEmpty ? 'Referred by $who${bonus != null && '$bonus' != '0' ? ' · you get +$bonus bonus days' : ''}$auto' : 'Valid code$auto';
          _refChecking = false;
        });
      } catch (e) {
        if (!mounted || _refCtrl.text.trim().toUpperCase() != code) return;
        setState(() { _refValid = false; _refMsg = _apiError(e, 'Invalid referral code'); _refChecking = false; });
      }
    });
  }

  Future<void> _register() async {
    if (!_phoneIsVerified) { Toast.error(context, 'Please verify your phone number first'); _goTo(_Step.phone); return; }
    if (_source == null) { Toast.error(context, 'Select how you discovered GymXBook'); return; }
    if (_source == 'referral' && _refCtrl.text.trim().isEmpty) { Toast.error(context, 'Enter the referral code you received from the gym owner'); return; }
    if (_refCtrl.text.trim().isNotEmpty && _refValid == false) { Toast.error(context, _refMsg ?? 'Invalid referral code'); return; }
    final ok = await ref.read(authProvider.notifier).register(
      referralCode: _refCtrl.text.trim().isEmpty ? null : _refCtrl.text.trim().toUpperCase(),
      businessName: _gymCtrl.text.trim(),
      name: _nameCtrl.text.trim(),
      phone: _phone,
      password: _passwordCtrl.text.trim(),
      address: _addressCtrl.text.trim(),
      city: _cityCtrl.text.trim(),
      acquisitionSource: _source!,
      acquisitionDetail: _sourceDetailCtrl.text.trim(),
    );
    if (!mounted) return;
    if (ok) {
      final refInfo = ref.read(authProvider.notifier).lastRegistrationReferral;
      Navigator.of(context).popUntil((route) => route.isFirst);
      if (refInfo != null) {
        final who = (refInfo['referrer_name'] ?? 'your friend').toString();
        final bonus = '${refInfo['bonus_days'] ?? 0}';
        await Future.delayed(const Duration(milliseconds: 400));
        if (!mounted) return;
        showAppSheet(
          context,
          child: Padding(
            padding: const EdgeInsets.fromLTRB(24, 8, 24, 24),
            child: Column(mainAxisSize: MainAxisSize.min, children: [
              Container(width: 72, height: 72, decoration: BoxDecoration(shape: BoxShape.circle, gradient: AppTheme.fireGradient), child: const Icon(Icons.card_giftcard_rounded, color: Colors.white, size: 36)),
              const SizedBox(height: 16),
              Text('Welcome gift unlocked 🎉', style: context.typo.titleLarge, textAlign: TextAlign.center),
              const SizedBox(height: 8),
              Text(
                bonus != '0'
                    ? 'Thanks to $who, you get +$bonus extra days FREE on your first plan. It\'s added automatically when you activate.'
                    : 'Your account is linked to $who\'s referral.',
                style: context.typo.bodyMedium?.copyWith(color: context.tokens.textSecondary),
                textAlign: TextAlign.center,
              ),
              const SizedBox(height: 20),
              FireButton(label: 'Let\'s go', onPressed: () => Navigator.pop(context)),
            ]),
          ),
        );
      } else {
        Toast.success(context, 'Your gym is ready!');
      }
    } else {
      Toast.error(context, ref.read(authProvider).error ?? 'Could not create account');
    }
  }

  void _back() {
    switch (_step) {
      case _Step.gym: Navigator.of(context).pop(); break;
      case _Step.phone: _goTo(_Step.gym); break;
      case _Step.otp: _goTo(_Step.phone); break;
      case _Step.owner: _goTo(_Step.phone); break;
      case _Step.source: _goTo(_Step.owner); break;
    }
  }

  // ── UI ─────────────────────────────────────────────────────────────────
  @override
  Widget build(BuildContext context) {
    final auth = ref.watch(authProvider);
    final t = context.tokens;
    return AuthFlowScaffold(
      stepIndex: _step.index,
      stepCount: _Step.values.length,
      onBack: _back,
      backEnabled: !_busy && !auth.isLoading,
      footer: Column(children: [
        if (_step == _Step.gym)
          Row(mainAxisAlignment: MainAxisAlignment.center, children: [
            Text('Already have an account?', style: GoogleFonts.poppins(color: t.textSecondary, fontSize: 13)),
            TextButton(onPressed: () => Navigator.of(context).pop(), child: const Text('Login')),
          ]),
        const AuthTrustLine(text: 'Free to start · no card required'),
      ]),
      child: switch (_step) {
        _Step.gym => _gymStep(),
        _Step.phone => _phoneStep(),
        _Step.otp => _otpStep(),
        _Step.owner => _ownerStep(),
        _Step.source => _sourceStep(auth.isLoading),
      },
    );
  }

  Widget _label(String s) => Padding(padding: const EdgeInsets.only(bottom: 7), child: Text(s, style: context.typo.labelMedium?.copyWith(fontWeight: FontWeight.w700)));

  /// "By continuing, you agree to our Terms & Conditions and Privacy Policy."
  Widget _termsLine() {
    final t = context.tokens;
    final base = GoogleFonts.poppins(color: t.textTertiary, fontSize: 11.5, height: 1.5);
    final link = base.copyWith(color: AppTheme.brand, fontWeight: FontWeight.w600, decoration: TextDecoration.underline, decorationColor: AppTheme.brand.withOpacity(.5));
    return Padding(
      padding: const EdgeInsets.only(top: 12),
      child: Text.rich(
        TextSpan(style: base, children: [
          const TextSpan(text: 'By continuing, you agree to our '),
          WidgetSpan(alignment: PlaceholderAlignment.baseline, baseline: TextBaseline.alphabetic, child: GestureDetector(onTap: () => _openUrl(termsUrl), child: Text('Terms & Conditions', style: link))),
          const TextSpan(text: ' and '),
          WidgetSpan(alignment: PlaceholderAlignment.baseline, baseline: TextBaseline.alphabetic, child: GestureDetector(onTap: () => _openUrl(privacyUrl), child: Text('Privacy Policy', style: link))),
          const TextSpan(text: '.'),
        ]),
        textAlign: TextAlign.center,
      ),
    );
  }

  Widget _gymStep() => Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
    const AuthHeadline('Register your\ngym business', 'Set up GymXBook for your gym in a few quick steps.'),
    _label('Gym / Business name'),
    TextField(
      controller: _gymCtrl,
      focusNode: _gymFocus,
      autofocus: true,
      textCapitalization: TextCapitalization.words,
      textInputAction: TextInputAction.done,
      onChanged: (_) => setState(() {}),
      onSubmitted: (_) => _continueGym(),
      decoration: const InputDecoration(prefixIcon: Icon(Icons.storefront_rounded), hintText: 'e.g. Nexa Fitness'),
    ),
    const SizedBox(height: 22),
    FireButton(label: 'Continue', icon: Icons.arrow_forward_rounded, onPressed: _gymCtrl.text.trim().isEmpty ? null : _continueGym),
    _termsLine(),
  ]);

  Widget _phoneStep() => Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
    const AuthHeadline('Verify your\nmobile number', 'This will be your login number. We\'ll send a one-time code on WhatsApp.'),
    _label('Mobile number'),
    AuthPhoneField(controller: _phoneCtrl, focusNode: _phoneFocus, autofocus: true, onChanged: (_) => setState(() {}), onSubmitted: _busy ? null : _sendOtp),
    if (_phoneIsVerified) ...[
      const SizedBox(height: 10),
      Row(children: [
        const Icon(Icons.verified_rounded, color: AppTheme.success, size: 16),
        const SizedBox(width: 6),
        Text('Verified', style: GoogleFonts.poppins(color: AppTheme.success, fontSize: 12.5, fontWeight: FontWeight.w600)),
      ]),
    ],
    const SizedBox(height: 22),
    FireButton(
      label: _phoneIsVerified ? 'Continue' : 'Send OTP on WhatsApp',
      icon: _phoneIsVerified ? Icons.arrow_forward_rounded : Icons.chat_rounded,
      loading: _busy,
      onPressed: _busy || !_phoneValid ? null : _sendOtp,
    ),
  ]);

  Widget _otpStep() => Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
    const AuthHeadline('Enter OTP', 'We sent a 6-digit code to your WhatsApp.'),
    AuthPhoneChip(phone: _phone, onChange: () => _goTo(_Step.phone)),
    const SizedBox(height: 18),
    _label('One-time password'),
    AuthOtpField(
      controller: _otpCtrl,
      focusNode: _otpFocus,
      onChanged: (v) { setState(() {}); if (v.length == 6 && !_busy) _verifyOtp(); },
      onSubmitted: _busy ? null : _verifyOtp,
    ),
    const SizedBox(height: 20),
    FireButton(label: 'Verify', icon: Icons.verified_rounded, loading: _busy, onPressed: _busy || _otpCtrl.text.length != 6 ? null : _verifyOtp),
    const SizedBox(height: 10),
    AuthResendRow(secondsLeft: _cooldown, busy: _busy, onResend: _sendOtp),
  ]);

  Widget _ownerStep() => Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
    const AuthHeadline('About you', 'Tell us who will manage this gym.'),
    _label('Your full name'),
    TextField(controller: _nameCtrl, focusNode: _nameFocus, textCapitalization: TextCapitalization.words, textInputAction: TextInputAction.next, decoration: const InputDecoration(prefixIcon: Icon(Icons.person_outline_rounded), hintText: 'Owner name')),
    const SizedBox(height: 14),
    _label('Address'),
    TextField(controller: _addressCtrl, textCapitalization: TextCapitalization.words, textInputAction: TextInputAction.next, decoration: const InputDecoration(prefixIcon: Icon(Icons.location_on_outlined), hintText: 'Gym address (optional)')),
    const SizedBox(height: 14),
    _label('City'),
    TextField(controller: _cityCtrl, textCapitalization: TextCapitalization.words, textInputAction: TextInputAction.next, decoration: const InputDecoration(prefixIcon: Icon(Icons.location_city_rounded), hintText: 'City (optional)')),
    const SizedBox(height: 14),
    _label('Create password'),
    TextField(
      controller: _passwordCtrl,
      obscureText: _obscure,
      textInputAction: TextInputAction.done,
      onSubmitted: (_) => _continueOwner(),
      decoration: InputDecoration(
        prefixIcon: const Icon(Icons.lock_outline_rounded),
        hintText: 'Minimum 6 characters',
        suffixIcon: IconButton(onPressed: () => setState(() => _obscure = !_obscure), icon: Icon(_obscure ? Icons.visibility_off_rounded : Icons.visibility_rounded, size: 20)),
      ),
    ),
    const SizedBox(height: 22),
    FireButton(label: 'Continue', icon: Icons.arrow_forward_rounded, onPressed: _continueOwner),
  ]);

  Widget _sourceStep(bool submitting) {
    final t = context.tokens;
    return Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
      const AuthHeadline('One last thing', 'How did you find GymXBook? This helps us reach more gym owners.'),
      Wrap(
        spacing: 8,
        runSpacing: 8,
        children: _sources.map((item) {
          final sel = _source == item.$1;
          return Pressable(
            radius: 14,
            onTap: () => setState(() => _source = item.$1),
            child: AnimatedContainer(
              duration: const Duration(milliseconds: 160),
              padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
              decoration: BoxDecoration(
                color: sel ? AppTheme.brand.withOpacity(.10) : t.surfaceAlt,
                border: Border.all(color: sel ? AppTheme.brand : t.border, width: sel ? 1.4 : 1),
                borderRadius: BorderRadius.circular(14),
              ),
              child: Row(mainAxisSize: MainAxisSize.min, children: [
                Icon(item.$3, size: 17, color: sel ? AppTheme.brand : t.textSecondary),
                const SizedBox(width: 7),
                Text(item.$2, style: GoogleFonts.poppins(fontSize: 12.5, fontWeight: FontWeight.w600, color: sel ? AppTheme.brand : t.text)),
              ]),
            ),
          );
        }).toList(),
      ),
      if (_source == 'sales_team' || _source == 'other') ...[
        const SizedBox(height: 14),
        TextField(
          controller: _sourceDetailCtrl,
          decoration: InputDecoration(hintText: _source == 'sales_team' ? 'Sales person name or code (optional)' : 'Tell us more (optional)', prefixIcon: const Icon(Icons.edit_note_rounded)),
        ),
      ],
      const SizedBox(height: 18),
      _label(_source == 'referral' ? 'Referral code from the gym owner' : 'Referral code (optional)'),
      TextField(
        controller: _refCtrl,
        textCapitalization: TextCapitalization.characters,
        inputFormatters: [FilteringTextInputFormatter.allow(RegExp(r'[a-zA-Z0-9]')), LengthLimitingTextInputFormatter(12)],
        onChanged: _onRefChanged,
        decoration: InputDecoration(
          hintText: 'e.g. GXB7K2QX',
          prefixIcon: const Icon(Icons.card_giftcard_rounded),
          suffixIcon: _refChecking
              ? const Padding(padding: EdgeInsets.all(12), child: SizedBox(width: 18, height: 18, child: CircularProgressIndicator(strokeWidth: 2)))
              : _refValid == true
                  ? const Icon(Icons.check_circle_rounded, color: AppTheme.success)
                  : _refValid == false
                      ? const Icon(Icons.error_rounded, color: AppTheme.danger)
                      : null,
          helperText: _refMsg,
          helperStyle: TextStyle(color: _refValid == true ? AppTheme.success : _refValid == false ? AppTheme.danger : null),
          helperMaxLines: 2,
        ),
      ),
      const SizedBox(height: 22),
      FireButton(label: 'Create my gym account', icon: Icons.rocket_launch_rounded, loading: submitting, onPressed: submitting ? null : _register),
      _termsLine(),
    ]);
  }
}
