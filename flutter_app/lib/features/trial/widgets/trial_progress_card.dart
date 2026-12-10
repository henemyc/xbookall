import 'dart:math' as math;

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:google_fonts/google_fonts.dart';
import 'package:gymxbook/core/widgets/ui.dart';
import 'package:gymxbook/features/trial/trial_provider.dart';

/// Dashboard card shown during the guided trial (Task 59).
///
/// Progress ring + "X days left · earn +N more", five milestone rows that
/// deep-link to the screen where the action happens, and a one-time
/// "+3 days unlocked" celebration when the server reports a newly awarded
/// milestone. Renders nothing when the gym is paid, paused, or finished setup.
class TrialProgressCard extends ConsumerStatefulWidget {
  final EdgeInsetsGeometry margin;
  const TrialProgressCard({super.key, this.margin = EdgeInsets.zero});

  @override
  ConsumerState<TrialProgressCard> createState() => _TrialProgressCardState();
}

class _TrialProgressCardState extends ConsumerState<TrialProgressCard> {
  bool _expanded = true;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _maybeCelebrate());
  }

  void _maybeCelebrate() {
    final t = ref.read(trialProvider);
    if (t.newlyAwarded.isEmpty || !mounted) return;
    final total = t.newlyAwarded.fold<int>(0, (s, a) => s + (int.tryParse(a['days'].toString()) ?? 0));
    final labels = t.newlyAwarded.map((a) => a['label'].toString()).join(', ');
    ref.read(trialProvider.notifier).consumeAwards();
    showAppSheet(
      context,
      child: Padding(
        padding: const EdgeInsets.fromLTRB(24, 8, 24, 24),
        child: Column(mainAxisSize: MainAxisSize.min, children: [
          // Vector celebration: glowing ring + bolt
          Container(
            width: 96,
            height: 96,
            decoration: BoxDecoration(
              shape: BoxShape.circle,
              gradient: AppTheme.fireGradient,
              boxShadow: [BoxShadow(color: AppTheme.brand.withOpacity(.35), blurRadius: 28, spreadRadius: 2)],
            ),
            child: const Icon(Icons.bolt_rounded, color: Colors.white, size: 52),
          ),
          const SizedBox(height: 16),
          Text(total > 0 ? '+$total trial days unlocked 🎉' : 'Milestone complete 🎉', style: context.typo.titleLarge, textAlign: TextAlign.center),
          const SizedBox(height: 8),
          Text('$labels — done. Your trial now runs till ${_fmt(t.endsAt)}.',
              style: context.typo.bodyMedium?.copyWith(color: context.tokens.textSecondary), textAlign: TextAlign.center),
          const SizedBox(height: 20),
          FireButton(label: 'Keep going', onPressed: () => Navigator.pop(context)),
        ]),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final t = ref.watch(trialProvider);
    ref.listen(trialProvider, (prev, next) {
      if (next.newlyAwarded.isNotEmpty) _maybeCelebrate();
    });

    if (!t.loaded || !t.isTrial || t.isPaused || !t.showChecklist) return const SizedBox.shrink();

    final tk = context.tokens;
    final pct = t.stepsTotal == 0 ? 0.0 : t.stepsDone / t.stepsTotal;
    final days = t.daysLeft ?? 0;
    final urgent = days <= 3;
    final accent = urgent ? AppTheme.danger : AppTheme.brand;

    return Padding(
      padding: widget.margin,
      child: SurfaceCard(
        padding: EdgeInsets.zero,
        radius: 24,
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          // ── Header ──
          Pressable(
            radius: 24,
            onTap: () => setState(() => _expanded = !_expanded),
            child: Padding(
              padding: const EdgeInsets.fromLTRB(16, 16, 12, 14),
              child: Row(children: [
                _Ring(
                  progress: pct,
                  color: accent,
                  child: Text('${t.stepsDone}/${t.stepsTotal}', style: GoogleFonts.spaceGrotesk(fontSize: 13, fontWeight: FontWeight.w800, color: tk.text)),
                ),
                const SizedBox(width: 14),
                Expanded(
                  child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                    Row(children: [
                      Flexible(child: Text('Set up your gym', maxLines: 1, overflow: TextOverflow.ellipsis, style: GoogleFonts.poppins(fontSize: 15, fontWeight: FontWeight.w800, color: tk.text))),
                      const SizedBox(width: 8),
                      Container(
                        padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                        decoration: BoxDecoration(color: accent.withOpacity(.12), borderRadius: BorderRadius.circular(999)),
                        child: Text(
                          days == 0 ? 'ENDS TODAY' : '$days DAYS LEFT',
                          style: GoogleFonts.poppins(fontSize: 10, fontWeight: FontWeight.w900, color: accent, letterSpacing: .4),
                        ),
                      ),
                    ]),
                    const SizedBox(height: 3),
                    Text(
                      t.bonusAvailable > 0
                          ? 'Earn +${t.bonusAvailable} more free days'
                          : t.daysEarned > 0
                              ? 'You earned +${t.daysEarned} bonus days'
                              : 'Each step unlocks more trial time',
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: GoogleFonts.poppins(fontSize: 12, color: tk.textSecondary, height: 1.3),
                    ),
                  ]),
                ),
                AnimatedRotation(
                  turns: _expanded ? 0.5 : 0,
                  duration: const Duration(milliseconds: 200),
                  child: Icon(Icons.keyboard_arrow_down_rounded, color: tk.textTertiary),
                ),
              ]),
            ),
          ),

          // ── Steps ──
          AnimatedCrossFade(
            duration: const Duration(milliseconds: 220),
            crossFadeState: _expanded ? CrossFadeState.showFirst : CrossFadeState.showSecond,
            secondChild: const SizedBox(width: double.infinity),
            firstChild: Column(children: [
              Divider(height: 1, color: tk.border),
              ...t.steps.map((s) => _StepRow(step: s, onTap: () => openTrialRoute(context, ref, (s['route'] ?? '').toString()))),
              Padding(
                padding: const EdgeInsets.fromLTRB(16, 4, 16, 14),
                child: Row(children: [
                  Icon(Icons.info_outline_rounded, size: 14, color: tk.textTertiary),
                  const SizedBox(width: 6),
                  Expanded(child: Text('Trial up to ${t.maxDays} days · ends ${_fmt(t.endsAt)}', style: GoogleFonts.poppins(fontSize: 11, color: tk.textTertiary))),
                ]),
              ),
            ]),
          ),
        ]),
      ),
    );
  }

  static String _fmt(String? ymd) {
    if (ymd == null || ymd.length < 10) return 'soon';
    const m = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
    final d = DateTime.tryParse(ymd);
    if (d == null) return ymd;
    return '${d.day} ${m[d.month - 1]}';
  }
}

class _StepRow extends StatelessWidget {
  final Map<String, dynamic> step;
  final VoidCallback onTap;
  const _StepRow({required this.step, required this.onTap});

  @override
  Widget build(BuildContext context) {
    final tk = context.tokens;
    final done = step['done'] == true;
    final target = int.tryParse(step['target'].toString()) ?? 1;
    final value = int.tryParse(step['value'].toString()) ?? 0;
    final days = int.tryParse(step['days'].toString()) ?? 0;
    final showCount = target > 1 && !done;

    return Pressable(
      radius: 0,
      onTap: done ? () {} : onTap,
      child: Padding(
        padding: const EdgeInsets.fromLTRB(16, 11, 12, 11),
        child: Row(children: [
          AnimatedContainer(
            duration: const Duration(milliseconds: 250),
            width: 26,
            height: 26,
            decoration: BoxDecoration(
              shape: BoxShape.circle,
              color: done ? AppTheme.success : Colors.transparent,
              border: Border.all(color: done ? AppTheme.success : tk.border, width: 1.6),
            ),
            child: done ? const Icon(Icons.check_rounded, size: 16, color: Colors.white) : null,
          ),
          const SizedBox(width: 12),
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text(
                step['label'].toString() + (showCount ? '  ($value/$target)' : ''),
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: GoogleFonts.poppins(
                  fontSize: 13.5,
                  fontWeight: FontWeight.w600,
                  color: done ? tk.textTertiary : tk.text,
                  decoration: done ? TextDecoration.lineThrough : null,
                ),
              ),
              if (!done) Text(step['hint'].toString(), maxLines: 2, overflow: TextOverflow.ellipsis, style: GoogleFonts.poppins(fontSize: 11.5, color: tk.textSecondary, height: 1.3)),
              if (showCount) ...[
                const SizedBox(height: 6),
                ClipRRect(
                  borderRadius: BorderRadius.circular(99),
                  child: LinearProgressIndicator(value: value / target, minHeight: 4, backgroundColor: tk.surfaceAlt, color: AppTheme.brand),
                ),
              ],
            ]),
          ),
          const SizedBox(width: 10),
          Container(
            padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
            decoration: BoxDecoration(color: (done ? AppTheme.success : AppTheme.brand).withOpacity(.10), borderRadius: BorderRadius.circular(8)),
            child: Text(done ? '+${days}d ✓' : '+${days}d',
                style: GoogleFonts.spaceGrotesk(fontSize: 11.5, fontWeight: FontWeight.w800, color: done ? AppTheme.success : AppTheme.brand)),
          ),
          if (!done) Icon(Icons.chevron_right_rounded, color: tk.textTertiary, size: 20),
        ]),
      ),
    );
  }
}

class _Ring extends StatelessWidget {
  final double progress;
  final Color color;
  final Widget child;
  const _Ring({required this.progress, required this.color, required this.child});

  @override
  Widget build(BuildContext context) {
    return SizedBox(
      width: 52,
      height: 52,
      child: TweenAnimationBuilder<double>(
        tween: Tween(begin: 0, end: progress.clamp(0, 1).toDouble()),
        duration: const Duration(milliseconds: 700),
        curve: Curves.easeOutCubic,
        builder: (_, v, __) => CustomPaint(painter: _RingPainter(v, color, context.tokens.surfaceAlt), child: Center(child: child)),
      ),
    );
  }
}

class _RingPainter extends CustomPainter {
  final double v;
  final Color color;
  final Color track;
  _RingPainter(this.v, this.color, this.track);

  @override
  void paint(Canvas c, Size s) {
    final r = s.width / 2 - 3;
    final center = Offset(s.width / 2, s.height / 2);
    c.drawCircle(center, r, Paint()..color = track..style = PaintingStyle.stroke..strokeWidth = 5);
    c.drawArc(
      Rect.fromCircle(center: center, radius: r),
      -math.pi / 2,
      2 * math.pi * v,
      false,
      Paint()..color = color..style = PaintingStyle.stroke..strokeWidth = 5..strokeCap = StrokeCap.round,
    );
  }

  @override
  bool shouldRepaint(_RingPainter o) => o.v != v || o.color != color;
}
