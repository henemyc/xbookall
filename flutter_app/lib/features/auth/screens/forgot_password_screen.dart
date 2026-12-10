import 'dart:async';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:google_fonts/google_fonts.dart';
import 'package:gymxbook/core/widgets/ui.dart';
import 'package:gymxbook/features/auth/providers/auth_provider.dart';
import 'package:gymxbook/features/auth/widgets/auth_flow_scaffold.dart';

/// Forgot password — full-screen stepped flow matching the login UI:
///   phone → WhatsApp OTP → new password.
class ForgotPasswordScreen extends ConsumerStatefulWidget {
  final String? initialPhone;
  const ForgotPasswordScreen({super.key, this.initialPhone});

  @override
  ConsumerState<ForgotPasswordScreen> createState() => _ForgotPasswordScreenState();
}

enum _Step { phone, otp, password }

class _ForgotPasswordScreenState extends ConsumerState<ForgotPasswordScreen> {
  late final _phoneCtrl = TextEditingController(text: widget.initialPhone ?? '');
  final _otpCtrl = TextEditingController();
  final _passCtrl = TextEditingController();
  final _confirmCtrl = TextEditingController();
  final _phoneFocus = FocusNode();
  final _otpFocus = FocusNode();
  final _passFocus = FocusNode();

  _Step _step = _Step.phone;
  bool _busy = false;
  bool _obscure = true;
  bool _otpVerified = false;
  int _requests = 0; // max 3 sends per screen
  int _resendIn = 0;
  Timer? _timer;

  @override
  void dispose() {
    _timer?.cancel();
    for (final c in [_phoneCtrl, _otpCtrl, _passCtrl, _confirmCtrl]) { c.dispose(); }
    for (final f in [_phoneFocus, _otpFocus, _passFocus]) { f.dispose(); }
    super.dispose();
  }

  String get _phone => _phoneCtrl.text.replaceAll(RegExp(r'[^0-9]'), '');
  bool get _phoneValid => RegExp(r'^[6-9]\d{9}$').hasMatch(_phone);

  void _focusLater(FocusNode n) => WidgetsBinding.instance.addPostFrameCallback((_) { if (mounted) n.requestFocus(); });

  void _goTo(_Step s) {
    setState(() => _step = s);
    switch (s) {
      case _Step.phone: _focusLater(_phoneFocus); break;
      case _Step.otp: _focusLater(_otpFocus); break;
      case _Step.password: _focusLater(_passFocus); break;
    }
  }

  void _startTimer() {
    _timer?.cancel();
    setState(() => _resendIn = 60);
    _timer = Timer.periodic(const Duration(seconds: 1), (t) {
      if (!mounted) { t.cancel(); return; }
      if (_resendIn <= 1) { t.cancel(); setState(() => _resendIn = 0); } else { setState(() => _resendIn--); }
    });
  }

  String _apiError(Object e, String fallback) {
    try {
      final data = (e as dynamic).response?.data;
      if (data is Map) return (data['error'] ?? data['message'] ?? fallback).toString();
    } catch (_) {}
    return fallback;
  }

  Future<void> _sendOtp() async {
    if (!_phoneValid) { Toast.error(context, 'Enter a valid 10-digit phone number'); return; }
    if (_requests >= 3) { Toast.error(context, 'OTP limit reached. Please try again later.'); return; }
    setState(() => _busy = true);
    try {
      await ref.read(authProvider.notifier).forgotSendOtp(_phone);
      if (!mounted) return;
      _requests++;
      _otpCtrl.clear();
      _otpVerified = false;
      setState(() => _busy = false);
      _startTimer();
      if (_step != _Step.otp) _goTo(_Step.otp);
      Toast.success(context, 'OTP sent on WhatsApp');
    } catch (e) {
      if (!mounted) return;
      setState(() => _busy = false);
      Toast.error(context, _apiError(e, 'Could not send OTP. Please try again.'));
    }
  }

  Future<void> _verifyOtp() async {
    final otp = _otpCtrl.text.trim();
    if (!RegExp(r'^\d{6}$').hasMatch(otp)) { Toast.error(context, 'Enter the 6-digit OTP'); return; }
    setState(() => _busy = true);
    try {
      final res = await ref.read(authProvider.notifier).forgotVerifyOtp(_phone, otp);
      if (!mounted) return;
      if (res['success'] == false) throw Exception(res['error'] ?? 'Invalid OTP');
      setState(() { _busy = false; _otpVerified = true; });
      _goTo(_Step.password);
    } catch (e) {
      if (!mounted) return;
      setState(() => _busy = false);
      Toast.error(context, _apiError(e, 'Invalid OTP. Please try again.'));
    }
  }

  Future<void> _reset() async {
    final p = _passCtrl.text.trim();
    final c = _confirmCtrl.text.trim();
    if (p.length < 6) { Toast.error(context, 'Password must be at least 6 characters'); return; }
    if (p != c) { Toast.error(context, 'Passwords do not match'); return; }
    setState(() => _busy = true);
    try {
      await ref.read(authProvider.notifier).forgotReset(_phone, _otpCtrl.text.trim(), p, c);
      if (!mounted) return;
      setState(() => _busy = false);
      Toast.success(context, 'Password reset. Please login with your new password.');
      Navigator.of(context).pop();
    } catch (e) {
      if (!mounted) return;
      setState(() => _busy = false);
      Toast.error(context, _apiError(e, 'Could not reset password. Please try again.'));
    }
  }

  void _back() {
    switch (_step) {
      case _Step.phone: Navigator.of(context).pop(); break;
      case _Step.otp: _goTo(_Step.phone); break;
      case _Step.password: _goTo(_Step.otp); break;
    }
  }

  @override
  Widget build(BuildContext context) {
    return AuthFlowScaffold(
      stepIndex: _step.index,
      stepCount: 3,
      onBack: _back,
      backEnabled: !_busy,
      footer: const AuthTrustLine(),
      child: switch (_step) {
        _Step.phone => _phoneStep(),
        _Step.otp => _otpStep(),
        _Step.password => _passwordStep(),
      },
    );
  }

  Widget _phoneStep() {
    return Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
      const AuthHeadline('Forgot your\npassword?', 'Enter your registered mobile number. We\'ll send a one-time code on WhatsApp.'),
      Text('Mobile number', style: context.typo.labelMedium?.copyWith(fontWeight: FontWeight.w700)),
      const SizedBox(height: 7),
      AuthPhoneField(controller: _phoneCtrl, focusNode: _phoneFocus, autofocus: true, onChanged: (_) => setState(() {}), onSubmitted: _busy ? null : _sendOtp),
      const SizedBox(height: 22),
      FireButton(label: 'Send OTP on WhatsApp', icon: Icons.chat_rounded, loading: _busy, onPressed: _busy || !_phoneValid ? null : _sendOtp),
    ]);
  }

  Widget _otpStep() {
    return Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
      const AuthHeadline('Verify OTP', 'We sent a 6-digit code to your WhatsApp.'),
      AuthPhoneChip(phone: _phone, onChange: () => _goTo(_Step.phone)),
      const SizedBox(height: 18),
      Text('One-time password', style: context.typo.labelMedium?.copyWith(fontWeight: FontWeight.w700)),
      const SizedBox(height: 7),
      AuthOtpField(
        controller: _otpCtrl,
        focusNode: _otpFocus,
        onChanged: (v) { setState(() {}); if (v.length == 6 && !_busy) _verifyOtp(); },
        onSubmitted: _busy ? null : _verifyOtp,
      ),
      const SizedBox(height: 20),
      FireButton(label: 'Verify', icon: Icons.verified_rounded, loading: _busy, onPressed: _busy || _otpCtrl.text.length != 6 ? null : _verifyOtp),
      const SizedBox(height: 10),
      AuthResendRow(secondsLeft: _resendIn, busy: _busy, onResend: _sendOtp),
      if (_requests >= 3)
        Center(child: Text('OTP limit reached (3/3). Try again later.', style: GoogleFonts.poppins(color: AppTheme.danger, fontSize: 12, fontWeight: FontWeight.w600))),
    ]);
  }

  Widget _passwordStep() {
    return Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
      const AuthHeadline('Set a new\npassword', 'Use at least 6 characters. You\'ll use this to login next time.'),
      AuthPhoneChip(phone: _phone),
      const SizedBox(height: 18),
      Text('New password', style: context.typo.labelMedium?.copyWith(fontWeight: FontWeight.w700)),
      const SizedBox(height: 7),
      TextField(
        controller: _passCtrl,
        focusNode: _passFocus,
        obscureText: _obscure,
        textInputAction: TextInputAction.next,
        decoration: InputDecoration(
          prefixIcon: const Icon(Icons.lock_outline_rounded),
          hintText: 'Minimum 6 characters',
          suffixIcon: IconButton(icon: Icon(_obscure ? Icons.visibility_off_rounded : Icons.visibility_rounded, size: 20), onPressed: () => setState(() => _obscure = !_obscure)),
        ),
      ),
      const SizedBox(height: 14),
      Text('Confirm password', style: context.typo.labelMedium?.copyWith(fontWeight: FontWeight.w700)),
      const SizedBox(height: 7),
      TextField(
        controller: _confirmCtrl,
        obscureText: _obscure,
        textInputAction: TextInputAction.go,
        onSubmitted: (_) => _busy ? null : _reset(),
        decoration: const InputDecoration(prefixIcon: Icon(Icons.lock_rounded), hintText: 'Re-enter password'),
      ),
      const SizedBox(height: 22),
      FireButton(label: 'Reset password', icon: Icons.check_rounded, loading: _busy, onPressed: _busy || !_otpVerified ? null : _reset),
    ]);
  }
}
