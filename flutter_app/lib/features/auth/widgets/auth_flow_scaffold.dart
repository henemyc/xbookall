import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:google_fonts/google_fonts.dart';
import 'package:gymxbook/core/widgets/ui.dart';

/// Shared chrome for the top-anchored, stepped auth flows (login, register,
/// forgot password): brand row with optional back button, step dots, glows,
/// animated step switching and a pinned footer.
class AuthFlowScaffold extends StatelessWidget {
  final int stepIndex;
  final int stepCount;
  final Widget child;
  final Widget? footer;
  final VoidCallback? onBack;
  final bool backEnabled;

  const AuthFlowScaffold({
    super.key,
    required this.stepIndex,
    required this.stepCount,
    required this.child,
    this.footer,
    this.onBack,
    this.backEnabled = true,
  });

  @override
  Widget build(BuildContext context) {
    final t = context.tokens;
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
                  Row(children: [
                    if (onBack != null)
                      Padding(
                        padding: const EdgeInsets.only(right: 6),
                        child: IconButton(
                          onPressed: backEnabled ? onBack : null,
                          icon: const Icon(Icons.arrow_back_rounded),
                          style: IconButton.styleFrom(backgroundColor: t.surfaceAlt),
                        ),
                      ),
                    Container(width: 46, height: 46, padding: const EdgeInsets.all(7), decoration: BoxDecoration(gradient: AppTheme.fireGradient, borderRadius: BorderRadius.circular(15)), child: Image.asset('assets/images/gymxbook_foreground_logo.png')),
                    const SizedBox(width: 10),
                    Text('GymXBook', style: GoogleFonts.spaceGrotesk(color: t.text, fontWeight: FontWeight.w700, fontSize: 21, letterSpacing: -.5)),
                  ]),
                  const SizedBox(height: 34),
                  AuthStepDots(index: stepIndex, count: stepCount),
                  const SizedBox(height: 18),
                  AnimatedSwitcher(
                    duration: const Duration(milliseconds: 220),
                    switchInCurve: Curves.easeOutCubic,
                    switchOutCurve: Curves.easeIn,
                    transitionBuilder: (c, anim) => FadeTransition(
                      opacity: anim,
                      child: SlideTransition(position: Tween(begin: const Offset(.06, 0), end: Offset.zero).animate(anim), child: c),
                    ),
                    child: KeyedSubtree(key: ValueKey(stepIndex), child: child),
                  ),
                ]),
              ),
            ),
            if (footer != null) Padding(padding: const EdgeInsets.fromLTRB(24, 6, 24, 14), child: footer),
          ]),
        ),
      ]),
    );
  }

  Widget _glow(double size, Color color) => Container(width: size, height: size, decoration: BoxDecoration(shape: BoxShape.circle, gradient: RadialGradient(colors: [color, color.withOpacity(0)])));
}

class AuthStepDots extends StatelessWidget {
  final int index;
  final int count;
  const AuthStepDots({super.key, required this.index, required this.count});

  @override
  Widget build(BuildContext context) {
    final t = context.tokens;
    return Row(children: List.generate(count, (i) {
      final active = i <= index;
      return AnimatedContainer(
        duration: const Duration(milliseconds: 220),
        margin: const EdgeInsets.only(right: 6),
        width: i == index ? 22 : 8,
        height: 8,
        decoration: BoxDecoration(color: active ? AppTheme.brand : t.borderStrong, borderRadius: BorderRadius.circular(8)),
      );
    }));
  }
}

/// Big headline + subtitle used at the top of every step.
class AuthHeadline extends StatelessWidget {
  final String title;
  final String subtitle;
  const AuthHeadline(this.title, this.subtitle, {super.key});

  @override
  Widget build(BuildContext context) {
    final t = context.tokens;
    return Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
      Text(title, style: GoogleFonts.spaceGrotesk(color: t.text, fontSize: 30, height: 1.05, fontWeight: FontWeight.w700, letterSpacing: -1.1)),
      const SizedBox(height: 8),
      Text(subtitle, style: GoogleFonts.poppins(color: t.textSecondary, fontSize: 13.5, height: 1.5)),
      const SizedBox(height: 26),
    ]);
  }
}

/// `+91 98765 43210 · Change` chip.
class AuthPhoneChip extends StatelessWidget {
  final String phone;
  final VoidCallback? onChange;
  const AuthPhoneChip({super.key, required this.phone, this.onChange});

  @override
  Widget build(BuildContext context) {
    final t = context.tokens;
    final pretty = phone.length == 10 ? '+91 ${phone.substring(0, 5)} ${phone.substring(5)}' : phone;
    return Container(
      padding: const EdgeInsets.fromLTRB(12, 8, 6, 8),
      decoration: BoxDecoration(color: t.surfaceAlt, borderRadius: BorderRadius.circular(12), border: Border.all(color: t.border)),
      child: Row(children: [
        Icon(Icons.phone_iphone_rounded, size: 18, color: t.textSecondary),
        const SizedBox(width: 8),
        Expanded(child: Text(pretty, style: GoogleFonts.poppins(color: t.text, fontSize: 14, fontWeight: FontWeight.w600))),
        if (onChange != null)
          TextButton(onPressed: onChange, style: TextButton.styleFrom(padding: const EdgeInsets.symmetric(horizontal: 10), minimumSize: Size.zero, tapTargetSize: MaterialTapTargetSize.shrinkWrap), child: const Text('Change')),
      ]),
    );
  }
}

/// `+91` prefixed 10-digit phone field.
class AuthPhoneField extends StatelessWidget {
  final TextEditingController controller;
  final FocusNode? focusNode;
  final bool enabled;
  final bool autofocus;
  final ValueChanged<String>? onChanged;
  final VoidCallback? onSubmitted;
  const AuthPhoneField({super.key, required this.controller, this.focusNode, this.enabled = true, this.autofocus = false, this.onChanged, this.onSubmitted});

  @override
  Widget build(BuildContext context) {
    final t = context.tokens;
    final valid = RegExp(r'^[6-9]\d{9}$').hasMatch(controller.text);
    return TextField(
      controller: controller,
      focusNode: focusNode,
      enabled: enabled,
      autofocus: autofocus,
      keyboardType: TextInputType.number,
      textInputAction: TextInputAction.done,
      inputFormatters: [FilteringTextInputFormatter.digitsOnly, LengthLimitingTextInputFormatter(10)],
      style: GoogleFonts.poppins(fontSize: 17, fontWeight: FontWeight.w600, letterSpacing: 1.2),
      onChanged: onChanged,
      onSubmitted: (_) => onSubmitted?.call(),
      decoration: InputDecoration(
        hintText: '10-digit number',
        hintStyle: GoogleFonts.poppins(fontSize: 15, fontWeight: FontWeight.w400, letterSpacing: 0, color: t.textTertiary),
        prefixIcon: Padding(padding: const EdgeInsets.only(left: 14, right: 10), child: Text('+91', style: GoogleFonts.poppins(fontSize: 16, fontWeight: FontWeight.w700, color: t.text))),
        prefixIconConstraints: const BoxConstraints(minWidth: 0, minHeight: 0),
        suffixIcon: valid ? const Icon(Icons.check_circle_rounded, color: AppTheme.success, size: 20) : null,
      ),
    );
  }
}

/// Centered, letter-spaced 6-digit OTP field.
class AuthOtpField extends StatelessWidget {
  final TextEditingController controller;
  final FocusNode? focusNode;
  final ValueChanged<String>? onChanged;
  final VoidCallback? onSubmitted;
  const AuthOtpField({super.key, required this.controller, this.focusNode, this.onChanged, this.onSubmitted});

  @override
  Widget build(BuildContext context) {
    final t = context.tokens;
    return TextField(
      controller: controller,
      focusNode: focusNode,
      keyboardType: TextInputType.number,
      textInputAction: TextInputAction.go,
      inputFormatters: [FilteringTextInputFormatter.digitsOnly, LengthLimitingTextInputFormatter(6)],
      style: GoogleFonts.poppins(fontSize: 22, fontWeight: FontWeight.w700, letterSpacing: 10),
      textAlign: TextAlign.center,
      onChanged: onChanged,
      onSubmitted: (_) => onSubmitted?.call(),
      decoration: InputDecoration(
        hintText: '••••••',
        hintStyle: GoogleFonts.poppins(fontSize: 22, letterSpacing: 10, color: t.textTertiary),
        counterText: '',
      ),
    );
  }
}

/// "Didn't get it?  Resend in 28s / Resend OTP"
class AuthResendRow extends StatelessWidget {
  final int secondsLeft;
  final bool busy;
  final VoidCallback onResend;
  const AuthResendRow({super.key, required this.secondsLeft, required this.busy, required this.onResend});

  @override
  Widget build(BuildContext context) {
    final t = context.tokens;
    return Row(mainAxisAlignment: MainAxisAlignment.center, children: [
      Text("Didn't get it?", style: GoogleFonts.poppins(color: t.textSecondary, fontSize: 13)),
      TextButton(
        onPressed: secondsLeft > 0 || busy ? null : onResend,
        child: Text(secondsLeft > 0 ? 'Resend in ${secondsLeft}s' : 'Resend OTP'),
      ),
    ]);
  }
}

/// Small shield footer line.
class AuthTrustLine extends StatelessWidget {
  final String text;
  const AuthTrustLine({super.key, this.text = 'Your account is protected and secure'});

  @override
  Widget build(BuildContext context) {
    final t = context.tokens;
    return Row(mainAxisAlignment: MainAxisAlignment.center, children: [
      Icon(Icons.shield_outlined, color: t.textTertiary, size: 14),
      const SizedBox(width: 6),
      Text(text, style: GoogleFonts.poppins(color: t.textTertiary, fontSize: 11)),
    ]);
  }
}
