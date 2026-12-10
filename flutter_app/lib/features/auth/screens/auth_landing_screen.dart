import 'dart:async';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:google_fonts/google_fonts.dart';
import 'package:gymxbook/core/widgets/ui.dart';
import 'package:gymxbook/features/auth/providers/auth_provider.dart';
import 'package:gymxbook/core/storage/secure_storage.dart';
import 'package:gymxbook/features/auth/screens/register_screen.dart';
import 'package:gymxbook/features/auth/screens/forgot_password_screen.dart';

/// Public auth entry point — a fixed, top-anchored stepped form (no bottom
/// sheet), in the style of modern Indian consumer apps:
///
///   step 0  phone number  → Continue (verifies the account exists)
///   step 1  password      → Login   |  Login with WhatsApp OTP
///   step 2  6-digit OTP   → Verify & Login (resend with countdown)
///
/// Registration still opens in its own locked sheet.
class AuthLandingScreen extends ConsumerStatefulWidget {
  /// 'owner' | 'member' | 'staff' — picked on first launch (see UserRoleChoice).
  /// Only owners see "Register your business".
  final String role;
  final Future<void> Function()? onChangeRole;
  const AuthLandingScreen({super.key, this.role = 'owner', this.onChangeRole});

  @override
  ConsumerState<AuthLandingScreen> createState() => _AuthLandingScreenState();
}

enum _Step { phone, password, otp }

class _AuthLandingScreenState extends ConsumerState<AuthLandingScreen> {
  final _phoneCtrl = TextEditingController();
  final _passwordCtrl = TextEditingController();
  final _otpCtrl = TextEditingController();
  final _phoneFocus = FocusNode();
  final _passFocus = FocusNode();
  final _otpFocus = FocusNode();

  _Step _step = _Step.phone;
  bool _obscure = true;
  bool _checking = false; // account-exists lookup
  bool _otpBusy = false; // sending OTP
  int _resendIn = 0;
  Timer? _resendTimer;

  static const Color _whatsapp = Color(0xFF25D366);

  @override
  void initState() {
    super.initState();
    ref.listenManual(authProvider, (previous, next) {
      if (next.isLoggedIn && mounted) {
        Navigator.of(context, rootNavigator: true).popUntil((route) => route.isFirst);
      }
    });
    Future.microtask(() async {
      final notice = await SecureStorage.consumeAuthNotice();
      if (mounted && notice != null && notice.isNotEmpty) _nativeToast(notice);
    });
  }

  static const MethodChannel _nativeToastChannel = MethodChannel('com.gymxbook.app/native_toast');

  Future<void> _nativeToast(String message, {bool error = false}) async {
    try {
      await _nativeToastChannel.invokeMethod<void>('show', {'message': message});
    } catch (_) {
      if (mounted) {
        if (error) {
          Toast.error(context, message);
        } else {
          Toast.success(context, message);
        }
      }
    }
  }

  @override
  void dispose() {
    _resendTimer?.cancel();
    _phoneCtrl.dispose();
    _passwordCtrl.dispose();
    _otpCtrl.dispose();
    _phoneFocus.dispose();
    _passFocus.dispose();
    _otpFocus.dispose();
    super.dispose();
  }

  // ── helpers ────────────────────────────────────────────────────────────
  String get _phone => _phoneCtrl.text.replaceAll(RegExp(r'[^0-9]'), '');
  bool get _phoneValid => RegExp(r'^[6-9]\d{9}$').hasMatch(_phone);

  String _apiError(Object error) {
    try {
      final data = (error as dynamic).response?.data;
      if (data is Map) return (data['error'] ?? data['message'] ?? 'Request failed').toString();
    } catch (_) {}
    return 'Request failed. Please try again.';
  }

  void _focusLater(FocusNode n) => WidgetsBinding.instance.addPostFrameCallback((_) { if (mounted) n.requestFocus(); });

  void _goTo(_Step s) {
    setState(() => _step = s);
    switch (s) {
      case _Step.phone: _focusLater(_phoneFocus); break;
      case _Step.password: _focusLater(_passFocus); break;
      case _Step.otp: _focusLater(_otpFocus); break;
    }
  }

  void _startResendTimer() {
    _resendTimer?.cancel();
    setState(() => _resendIn = 30);
    _resendTimer = Timer.periodic(const Duration(seconds: 1), (t) {
      if (!mounted) { t.cancel(); return; }
      if (_resendIn <= 1) { t.cancel(); setState(() => _resendIn = 0); } else { setState(() => _resendIn--); }
    });
  }

  // ── actions ────────────────────────────────────────────────────────────
  Future<void> _continue() async {
    if (!_phoneValid) { _nativeToast('Enter a valid 10-digit phone number', error: true); return; }
    setState(() => _checking = true);
    try {
      final exists = await ref.read(apiClientProvider).checkAccountExists(phone: _phone);
      if (!mounted) return;
      setState(() => _checking = false);
      if (exists) {
        _goTo(_Step.password);
      } else {
        _nativeToast('No account found with this number. Please register first.', error: true);
      }
    } catch (_) {
      if (!mounted) return;
      setState(() => _checking = false);
      _nativeToast('Could not verify this number. Check your connection.', error: true);
    }
  }

  Future<void> _login() async {
    final password = _passwordCtrl.text.trim();
    if (password.isEmpty) { _nativeToast('Password is required', error: true); return; }
    final ok = await ref.read(authProvider.notifier).login(email: _phone, password: password);
    if (!mounted) return;
    if (ok) {
      _nativeToast('Welcome back!');
    } else {
      _nativeToast(ref.read(authProvider).error ?? 'Could not sign in. Please try again.', error: true);
    }
  }

  Future<void> _sendOtp() async {
    if (!_phoneValid) { _nativeToast('Enter a valid 10-digit phone number', error: true); return; }
    setState(() => _otpBusy = true);
    try {
      await ref.read(authProvider.notifier).sendLoginOtp(_phone);
      if (!mounted) return;
      setState(() => _otpBusy = false);
      _otpCtrl.clear();
      _startResendTimer();
      if (_step != _Step.otp) _goTo(_Step.otp);
      _nativeToast('OTP sent on WhatsApp');
    } catch (e) {
      if (!mounted) return;
      setState(() => _otpBusy = false);
      _nativeToast(_apiError(e), error: true);
    }
  }

  Future<void> _verifyOtp() async {
    final otp = _otpCtrl.text.trim();
    if (!RegExp(r'^\d{6}$').hasMatch(otp)) { _nativeToast('Enter the 6-digit OTP', error: true); return; }
    final ok = await ref.read(authProvider.notifier).loginWithOtp(phone: _phone, otp: otp);
    if (!mounted || ok) return;
    _nativeToast(ref.read(authProvider).error ?? 'OTP login failed', error: true);
  }

  void _openRegister() {
    Navigator.of(context).push(MaterialPageRoute(builder: (_) => const RegisterScreen()));
  }

  void _openForgot() {
    Navigator.of(context).push(MaterialPageRoute(builder: (_) => ForgotPasswordScreen(initialPhone: _phone)));
  }

  bool get _isOwner => widget.role == 'owner';

  String get _roleLabel {
    switch (widget.role) {
      case 'member': return 'Gym Member';
      case 'staff': return 'Gym Staff';
      default: return 'Gym Owner';
    }
  }

  // ── UI ─────────────────────────────────────────────────────────────────
  @override
  Widget build(BuildContext context) {
    final t = context.tokens;
    final auth = ref.watch(authProvider);
    return Scaffold(
      backgroundColor: t.bg,
      resizeToAvoidBottomInset: true,
      body: Stack(children: [
        Positioned(top: -90, right: -60, child: _glow(260, AppTheme.brand.withOpacity(.15))),
        Positioned(bottom: 80, left: -90, child: _glow(220, AppTheme.brandAmber.withOpacity(.10))),
        SafeArea(
          child: Column(children: [
            Expanded(
              child: SingleChildScrollView(
                keyboardDismissBehavior: ScrollViewKeyboardDismissBehavior.onDrag,
                padding: const EdgeInsets.fromLTRB(24, 18, 24, 16),
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  // Brand row (+ back when past step 0)
                  Row(children: [
                    if (_step != _Step.phone)
                      Padding(
                        padding: const EdgeInsets.only(right: 6),
                        child: IconButton(
                          onPressed: auth.isLoading ? null : () => _goTo(_step == _Step.otp ? _Step.password : _Step.phone),
                          icon: const Icon(Icons.arrow_back_rounded),
                          style: IconButton.styleFrom(backgroundColor: t.surfaceAlt),
                        ),
                      ),
                    Container(width: 46, height: 46, padding: const EdgeInsets.all(7), decoration: BoxDecoration(gradient: AppTheme.fireGradient, borderRadius: BorderRadius.circular(15)), child: Image.asset('assets/images/gymxbook_foreground_logo.png')),
                    const SizedBox(width: 10),
                    Text('GymXBook', style: GoogleFonts.spaceGrotesk(color: t.text, fontWeight: FontWeight.w700, fontSize: 21, letterSpacing: -.5)),
                    const Spacer(),
                    // Role pill — tap to go back to "Who are you?"
                    if (_step == _Step.phone && widget.onChangeRole != null)
                      Pressable(
                        radius: 20,
                        onTap: () => widget.onChangeRole!(),
                        child: Container(
                          padding: const EdgeInsets.fromLTRB(10, 6, 8, 6),
                          decoration: BoxDecoration(color: t.surfaceAlt, borderRadius: BorderRadius.circular(20), border: Border.all(color: t.border)),
                          child: Row(mainAxisSize: MainAxisSize.min, children: [
                            Text(_roleLabel, style: GoogleFonts.poppins(color: t.textSecondary, fontSize: 11.5, fontWeight: FontWeight.w600)),
                            const SizedBox(width: 2),
                            Icon(Icons.expand_more_rounded, size: 16, color: t.textTertiary),
                          ]),
                        ),
                      ),
                  ]),
                  const SizedBox(height: 34),
                  _StepDots(index: _step.index),
                  const SizedBox(height: 18),
                  AnimatedSwitcher(
                    duration: const Duration(milliseconds: 220),
                    switchInCurve: Curves.easeOutCubic,
                    switchOutCurve: Curves.easeIn,
                    transitionBuilder: (child, anim) => FadeTransition(
                      opacity: anim,
                      child: SlideTransition(position: Tween(begin: const Offset(.06, 0), end: Offset.zero).animate(anim), child: child),
                    ),
                    child: KeyedSubtree(key: ValueKey(_step), child: _buildStep(context, auth.isLoading)),
                  ),
                ]),
              ),
            ),
            // Footer — register + trust line
            Padding(
              padding: const EdgeInsets.fromLTRB(24, 6, 24, 14),
              child: Column(children: [
                if (_step == _Step.phone && _isOwner)
                  Row(mainAxisAlignment: MainAxisAlignment.center, children: [
                    Text('New gym owner?', style: GoogleFonts.poppins(color: t.textSecondary, fontSize: 13)),
                    TextButton(onPressed: _openRegister, child: const Text('Register your business')),
                  ]),
                if (_step == _Step.phone && !_isOwner)
                  Padding(
                    padding: const EdgeInsets.only(bottom: 8),
                    child: Text(
                      widget.role == 'member'
                          ? 'Use the mobile number registered at your gym. Your gym adds you — no sign-up needed.'
                          : 'Use the mobile number your gym owner added for you.',
                      textAlign: TextAlign.center,
                      style: GoogleFonts.poppins(color: t.textSecondary, fontSize: 12, height: 1.45),
                    ),
                  ),
                Row(mainAxisAlignment: MainAxisAlignment.center, children: [
                  Icon(Icons.shield_outlined, color: t.textTertiary, size: 14),
                  const SizedBox(width: 6),
                  Text('Your account is protected and secure', style: GoogleFonts.poppins(color: t.textTertiary, fontSize: 11)),
                ]),
              ]),
            ),
          ]),
        ),
      ]),
    );
  }

  Widget _buildStep(BuildContext context, bool busy) {
    switch (_step) {
      case _Step.phone: return _phoneStep(context);
      case _Step.password: return _passwordStep(context, busy);
      case _Step.otp: return _otpStep(context, busy);
    }
  }

  Widget _headline(BuildContext context, String title, String sub) {
    final t = context.tokens;
    return Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
      Text(title, style: GoogleFonts.spaceGrotesk(color: t.text, fontSize: 30, height: 1.05, fontWeight: FontWeight.w700, letterSpacing: -1.1)),
      const SizedBox(height: 8),
      Text(sub, style: GoogleFonts.poppins(color: t.textSecondary, fontSize: 13.5, height: 1.5)),
      const SizedBox(height: 26),
    ]);
  }

  /// "+91 98765 43210  · Change" row shown on steps 1–2.
  Widget _phoneChip(BuildContext context) {
    final t = context.tokens;
    final p = _phone;
    final pretty = p.length == 10 ? '+91 ${p.substring(0, 5)} ${p.substring(5)}' : p;
    return Container(
      padding: const EdgeInsets.fromLTRB(12, 8, 6, 8),
      decoration: BoxDecoration(color: t.surfaceAlt, borderRadius: BorderRadius.circular(12), border: Border.all(color: t.border)),
      child: Row(children: [
        Icon(Icons.phone_iphone_rounded, size: 18, color: t.textSecondary),
        const SizedBox(width: 8),
        Expanded(child: Text(pretty, style: GoogleFonts.poppins(color: t.text, fontSize: 14, fontWeight: FontWeight.w600))),
        TextButton(onPressed: () => _goTo(_Step.phone), style: TextButton.styleFrom(padding: const EdgeInsets.symmetric(horizontal: 10), minimumSize: Size.zero, tapTargetSize: MaterialTapTargetSize.shrinkWrap), child: const Text('Change')),
      ]),
    );
  }

  Widget _phoneStep(BuildContext context) {
    final t = context.tokens;
    return Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
      _headline(context, 'Enter your\nmobile number', 'We\'ll check your account and take you to the next step.'),
      Text('Mobile number', style: context.typo.labelMedium?.copyWith(fontWeight: FontWeight.w700)),
      const SizedBox(height: 7),
      TextField(
        controller: _phoneCtrl,
        focusNode: _phoneFocus,
        autofocus: true,
        keyboardType: TextInputType.number,
        textInputAction: TextInputAction.done,
        inputFormatters: [FilteringTextInputFormatter.digitsOnly, LengthLimitingTextInputFormatter(10)],
        style: GoogleFonts.poppins(fontSize: 17, fontWeight: FontWeight.w600, letterSpacing: 1.2),
        onChanged: (_) => setState(() {}),
        onSubmitted: (_) => _checking ? null : _continue(),
        decoration: InputDecoration(
          hintText: '10-digit number',
          hintStyle: GoogleFonts.poppins(fontSize: 15, fontWeight: FontWeight.w400, letterSpacing: 0, color: t.textTertiary),
          prefixIcon: Padding(
            padding: const EdgeInsets.only(left: 14, right: 10),
            child: Text('+91', style: GoogleFonts.poppins(fontSize: 16, fontWeight: FontWeight.w700, color: t.text)),
          ),
          prefixIconConstraints: const BoxConstraints(minWidth: 0, minHeight: 0),
          suffixIcon: _phoneValid ? const Icon(Icons.check_circle_rounded, color: AppTheme.success, size: 20) : null,
        ),
      ),
      const SizedBox(height: 22),
      FireButton(label: 'Continue', icon: Icons.arrow_forward_rounded, loading: _checking, onPressed: _checking || !_phoneValid ? null : _continue),
    ]);
  }

  Widget _passwordStep(BuildContext context, bool busy) {
    final t = context.tokens;
    return Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
      _headline(context, 'Welcome back', 'Enter your password, or get a one-time code on WhatsApp.'),
      _phoneChip(context),
      const SizedBox(height: 18),
      Text('Password', style: context.typo.labelMedium?.copyWith(fontWeight: FontWeight.w700)),
      const SizedBox(height: 7),
      TextField(
        controller: _passwordCtrl,
        focusNode: _passFocus,
        obscureText: _obscure,
        textInputAction: TextInputAction.go,
        onSubmitted: (_) => busy ? null : _login(),
        decoration: InputDecoration(
          prefixIcon: const Icon(Icons.lock_outline_rounded),
          hintText: 'Enter your password',
          suffixIcon: IconButton(icon: Icon(_obscure ? Icons.visibility_off_rounded : Icons.visibility_rounded, size: 20), onPressed: () => setState(() => _obscure = !_obscure)),
        ),
      ),
      Align(
        alignment: Alignment.centerRight,
        child: TextButton(
          onPressed: busy ? null : _openForgot,
          style: TextButton.styleFrom(padding: const EdgeInsets.symmetric(horizontal: 4, vertical: 8), minimumSize: Size.zero, tapTargetSize: MaterialTapTargetSize.shrinkWrap),
          child: const Text('Forgot password?'),
        ),
      ),
      const SizedBox(height: 10),
      FireButton(label: 'Login', icon: Icons.login_rounded, loading: busy, onPressed: busy ? null : _login),
      const SizedBox(height: 14),
      Row(children: [
        Expanded(child: Divider(color: t.border)),
        Padding(padding: const EdgeInsets.symmetric(horizontal: 10), child: Text('or', style: GoogleFonts.poppins(color: t.textTertiary, fontSize: 12))),
        Expanded(child: Divider(color: t.border)),
      ]),
      const SizedBox(height: 14),
      SizedBox(
        width: double.infinity,
        height: 54,
        child: OutlinedButton.icon(
          onPressed: busy || _otpBusy ? null : _sendOtp,
          icon: _otpBusy
              ? const SizedBox(width: 18, height: 18, child: CircularProgressIndicator(strokeWidth: 2.2, color: _whatsapp))
              : const Icon(Icons.chat_rounded, color: _whatsapp),
          label: Text('Login with WhatsApp OTP', style: GoogleFonts.poppins(fontWeight: FontWeight.w700, fontSize: 14.5, color: t.text)),
          style: OutlinedButton.styleFrom(
            backgroundColor: _whatsapp.withOpacity(.07),
            side: BorderSide(color: _whatsapp.withOpacity(.55), width: 1.3),
            shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16)),
          ),
        ),
      ),
    ]);
  }

  Widget _otpStep(BuildContext context, bool busy) {
    final t = context.tokens;
    return Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
      _headline(context, 'Verify OTP', 'We sent a 6-digit code to your WhatsApp.'),
      _phoneChip(context),
      const SizedBox(height: 18),
      Text('One-time password', style: context.typo.labelMedium?.copyWith(fontWeight: FontWeight.w700)),
      const SizedBox(height: 7),
      TextField(
        controller: _otpCtrl,
        focusNode: _otpFocus,
        keyboardType: TextInputType.number,
        textInputAction: TextInputAction.go,
        inputFormatters: [FilteringTextInputFormatter.digitsOnly, LengthLimitingTextInputFormatter(6)],
        style: GoogleFonts.poppins(fontSize: 22, fontWeight: FontWeight.w700, letterSpacing: 10),
        textAlign: TextAlign.center,
        onChanged: (v) { setState(() {}); if (v.length == 6 && !busy) _verifyOtp(); },
        onSubmitted: (_) => busy ? null : _verifyOtp(),
        decoration: InputDecoration(
          hintText: '••••••',
          hintStyle: GoogleFonts.poppins(fontSize: 22, letterSpacing: 10, color: t.textTertiary),
          counterText: '',
        ),
      ),
      const SizedBox(height: 20),
      FireButton(label: 'Verify & Login', icon: Icons.verified_rounded, loading: busy, onPressed: busy || _otpCtrl.text.length != 6 ? null : _verifyOtp),
      const SizedBox(height: 10),
      Row(mainAxisAlignment: MainAxisAlignment.center, children: [
        Text("Didn't get it?", style: GoogleFonts.poppins(color: t.textSecondary, fontSize: 13)),
        TextButton(
          onPressed: _resendIn > 0 || _otpBusy ? null : _sendOtp,
          child: Text(_resendIn > 0 ? 'Resend in ${_resendIn}s' : 'Resend OTP'),
        ),
      ]),
      Center(child: TextButton(onPressed: busy ? null : () => _goTo(_Step.password), child: const Text('Use password instead'))),
    ]);
  }

  Widget _glow(double size, Color color) => Container(width: size, height: size, decoration: BoxDecoration(shape: BoxShape.circle, gradient: RadialGradient(colors: [color, color.withOpacity(0)])));
}

/// Three small progress dots: phone → password/OTP → done.
class _StepDots extends StatelessWidget {
  final int index;
  const _StepDots({required this.index});

  @override
  Widget build(BuildContext context) {
    final t = context.tokens;
    return Row(children: List.generate(3, (i) {
      final active = i <= (index == 2 ? 1 : index);
      return AnimatedContainer(
        duration: const Duration(milliseconds: 220),
        margin: const EdgeInsets.only(right: 6),
        width: i == (index == 2 ? 1 : index) ? 22 : 8,
        height: 8,
        decoration: BoxDecoration(
          color: active ? AppTheme.brand : t.borderStrong,
          borderRadius: BorderRadius.circular(8),
        ),
      );
    }));
  }
}
