import 'dart:async';
import 'package:cached_network_image/cached_network_image.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:google_fonts/google_fonts.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:gymxbook/core/widgets/ui.dart';

/// Banner payload from `GET /dashboard` → `banners[]` (see BannerService::serialise).
class HeroBanner {
  final int id;
  final String type; // image | text
  final String? imageUrl, title, subtitle, buttonLabel, gradient, icon, actionType, actionValue, frequency;
  final bool dismissible;

  HeroBanner.fromMap(Map<String, dynamic> m)
      : id = int.tryParse('${m['id']}') ?? 0,
        type = (m['type'] ?? 'image').toString(),
        imageUrl = m['image_url']?.toString(),
        title = m['title']?.toString(),
        subtitle = m['subtitle']?.toString(),
        buttonLabel = m['button_label']?.toString(),
        gradient = m['gradient']?.toString(),
        icon = m['icon']?.toString(),
        actionType = m['action_type']?.toString(),
        actionValue = m['action_value']?.toString(),
        frequency = (m['frequency'] ?? 'always').toString(),
        dismissible = m['dismissible'] == true;

  bool get hasAction => actionType != null && actionType != 'none' && (actionValue ?? '').isNotEmpty;
}

/// Dashboard hero slider: slide 0 is always the built-in greeting / trial-offer
/// card; Super-Admin banners follow. Auto-slides, pauses on touch and when the
/// app is backgrounded, respects per-banner frequency (daily / once) and dismiss.
class HeroSlider extends StatefulWidget {
  final Widget firstSlide;
  final List<HeroBanner> banners;
  final double height;
  final Duration interval;
  final void Function(HeroBanner banner)? onTap;
  final void Function(HeroBanner banner)? onImpression;

  const HeroSlider({
    super.key,
    required this.firstSlide,
    required this.banners,
    this.height = 156,
    this.interval = const Duration(seconds: 5),
    this.onTap,
    this.onImpression,
  });

  @override
  State<HeroSlider> createState() => _HeroSliderState();
}

class _HeroSliderState extends State<HeroSlider> with WidgetsBindingObserver {
  // Virtual page space for infinite looping: real index = virtual % _count.
  static const int _loopBase = 100000;
  static const double _shadowRoom = 26; // space below cards so the drop-shadow is never clipped
  static const double _gap = 8;         // half the visible gap between neighbouring slides while swiping

  late final PageController _ctrl;
  Timer? _timer;
  final ValueNotifier<double> _page = ValueNotifier(_loopBase.toDouble()); // dots listen to this only
  bool _userTouching = false;
  bool _appActive = true;
  bool _animating = false;
  List<HeroBanner> _visible = const [];
  final Set<int> _seen = {};
  SharedPreferences? _prefs;
  final GlobalKey _measureKey = GlobalKey();
  double? _cardHeight; // measured from the real greeting / offer card

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    _ctrl = PageController(initialPage: _loopBase)
      ..addListener(() { if (_ctrl.hasClients) _page.value = _ctrl.page ?? _page.value; });
    _prepare();
  }

  void _measure() {
    final box = _measureKey.currentContext?.findRenderObject() as RenderBox?;
    if (box == null || !box.hasSize) return;
    final h = box.size.height;
    if (h > 0 && (_cardHeight == null || (h - _cardHeight!).abs() > 0.5)) setState(() => _cardHeight = h);
  }

  @override
  void didUpdateWidget(covariant HeroSlider old) {
    super.didUpdateWidget(old);
    if (old.banners != widget.banners) _prepare();
  }

  Future<void> _prepare() async {
    _prefs ??= await SharedPreferences.getInstance();
    final today = DateTime.now();
    final dayKey = '${today.year}-${today.month}-${today.day}';
    final out = <HeroBanner>[];
    for (final b in widget.banners) {
      if (_prefs!.getBool('banner_dismissed_${b.id}') == true) continue;
      if (b.frequency == 'once' && _prefs!.getBool('banner_shown_${b.id}') == true) continue;
      if (b.frequency == 'daily' && _prefs!.getString('banner_day_${b.id}') == dayKey) continue;
      out.add(b);
    }
    if (!mounted) return;
    setState(() => _visible = out);
    // mark shown for frequency rules
    for (final b in out) {
      if (b.frequency == 'once') _prefs!.setBool('banner_shown_${b.id}', true);
      if (b.frequency == 'daily') _prefs!.setString('banner_day_${b.id}', dayKey);
    }
    _restart();
  }

  int get _count => 1 + _visible.length;
  int _real(int virtual) => virtual % _count;

  void _restart() {
    _timer?.cancel();
    if (_count <= 1) return;
    _timer = Timer.periodic(widget.interval, (_) => _advance());
  }

  Future<void> _advance() async {
    if (!mounted || _userTouching || _animating || !_appActive || !_ctrl.hasClients) return;
    _animating = true;
    try {
      await _ctrl.animateToPage(
        (_ctrl.page ?? _loopBase).round() + 1,
        duration: const Duration(milliseconds: 900),
        curve: Curves.easeInOutCubicEmphasized,
      );
    } finally {
      _animating = false;
    }
  }

  void _onPageChanged(int virtual) {
    final i = _real(virtual);
    if (i <= 0 || i > _visible.length) return;
    final b = _visible[i - 1];
    if (_seen.add(b.id)) widget.onImpression?.call(b);
  }

  Future<void> _dismiss(HeroBanner b) async {
    HapticFeedback.selectionClick();
    await _prefs?.setBool('banner_dismissed_${b.id}', true);
    if (!mounted) return;
    setState(() => _visible = _visible.where((x) => x.id != b.id).toList());
    if (_ctrl.hasClients) _ctrl.jumpToPage(_loopBase); // back to greeting, keeps loop maths valid
    _restart();
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    _appActive = state == AppLifecycleState.resumed;
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    _timer?.cancel();
    _ctrl.dispose();
    _page.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    // No banners → exactly the old behaviour (intrinsic-height greeting card).
    if (_visible.isEmpty) return widget.firstSlide;

    // Measure the real greeting/offer card after layout so the slider is never shorter than it.
    WidgetsBinding.instance.addPostFrameCallback((_) => _measure());
    final height = (_cardHeight ?? widget.height).clamp(widget.height, 400.0);

    return Stack(children: [
      // Invisible, non-interactive copy used purely for height measurement.
      Positioned(
        left: 0, right: 0, top: 0,
        // Offstage = laid out but never painted / hit-tested; TickerMode(false) = the
        // hidden copy's animations (e.g. trial-offer countdown) don't run at all.
        child: Offstage(
          child: TickerMode(
            enabled: false,
            child: KeyedSubtree(key: _measureKey, child: widget.firstSlide),
          ),
        ),
      ),
      Column(children: [
        // The PageView is widened by _gap on both sides and each page gets _gap horizontal
        // padding: the resting card still lines up with the 16px screen margin, but while
        // swiping there's a visible 2×_gap space between neighbouring cards.
        SizedBox(
          height: height + _shadowRoom,
          child: OverflowBox(
            maxWidth: double.infinity,
            alignment: Alignment.center,
            child: LayoutBuilder(builder: (context, _) {
              final w = MediaQuery.of(context).size.width - 32 + _gap * 2;
              return SizedBox(
                width: w,
                child: Listener(
                  onPointerDown: (_) => _userTouching = true,
                  onPointerUp: (_) { _userTouching = false; _restart(); }, // give the user a full interval after swiping
                  onPointerCancel: (_) { _userTouching = false; _restart(); },
                  child: PageView.builder(
                    controller: _ctrl,
                    physics: const PageScrollPhysics(parent: BouncingScrollPhysics()),
                    allowImplicitScrolling: true, // pre-builds neighbours → no jank on first swipe
                    onPageChanged: _onPageChanged,
                    itemBuilder: (context, virtual) {
                      final i = _real(virtual);
                      final slide = i == 0
                          ? widget.firstSlide
                          : _BannerSlide(banner: _visible[i - 1], onTap: widget.onTap, onDismiss: _dismiss);
                      return Padding(
                        padding: const EdgeInsets.fromLTRB(_gap, 0, _gap, _shadowRoom),
                        child: SizedBox(height: height, child: slide),
                      );
                    },
                  ),
                ),
              );
            }),
          ),
        ),
        ValueListenableBuilder<double>(
          valueListenable: _page,
          builder: (_, p, __) => _Dots(count: _count, page: p % _count),
        ),
      ]),
    ]);
  }
}

class _Dots extends StatelessWidget {
  final int count;
  final double page; // 0..count (fractional), wraps
  const _Dots({required this.count, required this.page});
  @override
  Widget build(BuildContext context) {
    final t = context.tokens;
    return Row(
      mainAxisAlignment: MainAxisAlignment.center,
      children: List.generate(count, (i) {
        // circular distance so the last→first wrap animates smoothly
        var d = (page - i).abs();
        d = d > count / 2 ? count - d : d;
        final active = (1 - d).clamp(0.0, 1.0); // 0..1 continuous
        return AnimatedContainer(
          duration: const Duration(milliseconds: 120),
          margin: const EdgeInsets.symmetric(horizontal: 3),
          width: 6 + 12 * active,
          height: 6,
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(6),
            color: Color.lerp(t.border, AppTheme.brand, active),
          ),
        );
      }),
    );
  }
}

class _BannerSlide extends StatelessWidget {
  final HeroBanner banner;
  final void Function(HeroBanner)? onTap;
  final Future<void> Function(HeroBanner) onDismiss;
  const _BannerSlide({required this.banner, required this.onTap, required this.onDismiss});

  static LinearGradient _gradient(String? key) {
    switch (key) {
      case 'dark':
        return AppTheme.darkHeroGradient;
      case 'purple':
        return const LinearGradient(begin: Alignment.topLeft, end: Alignment.bottomRight, colors: [Color(0xFF8B5CF6), Color(0xFF7C3AED)]);
      case 'green':
        return const LinearGradient(begin: Alignment.topLeft, end: Alignment.bottomRight, colors: [Color(0xFF16C784), Color(0xFF0EA371)]);
      case 'blue':
        return const LinearGradient(begin: Alignment.topLeft, end: Alignment.bottomRight, colors: [Color(0xFF3B9EFF), Color(0xFF2563EB)]);
      default:
        return AppTheme.fireGradient;
    }
  }

  static IconData _icon(String? name) {
    switch (name) {
      case 'card_giftcard': return Icons.card_giftcard_rounded;
      case 'workspace_premium': return Icons.workspace_premium_rounded;
      case 'campaign': return Icons.campaign_rounded;
      case 'bolt': return Icons.bolt_rounded;
      case 'whatsapp': case 'chat': return Icons.chat_rounded;
      case 'star': return Icons.star_rounded;
      case 'celebration': return Icons.celebration_rounded;
      case 'local_offer': return Icons.local_offer_rounded;
      case 'people': return Icons.people_rounded;
      case 'trending_up': return Icons.trending_up_rounded;
      default: return Icons.auto_awesome_rounded;
    }
  }

  @override
  Widget build(BuildContext context) {
    final isImage = banner.type == 'image' && (banner.imageUrl ?? '').isNotEmpty;
    final hasText = (banner.title ?? '').isNotEmpty || (banner.subtitle ?? '').isNotEmpty;

    // Decode the image at (about) the on-screen pixel size instead of full resolution —
    // a 1200px banner decoded at ~1080px on a 3x phone is ~4x less RAM than raw.
    final mq = MediaQuery.of(context);
    final decodeWidth = ((mq.size.width - 32) * mq.devicePixelRatio).round().clamp(320, 1600);

    Widget content = Stack(fit: StackFit.expand, children: [
      if (isImage)
        CachedNetworkImage(
          imageUrl: banner.imageUrl!,
          fit: BoxFit.cover,
          memCacheWidth: decodeWidth,
          fadeInDuration: const Duration(milliseconds: 250),
          placeholder: (_, __) => Container(decoration: BoxDecoration(gradient: _gradient(banner.gradient))),
          errorWidget: (_, __, ___) => Container(decoration: BoxDecoration(gradient: _gradient(banner.gradient))),
        )
      else
        Container(decoration: BoxDecoration(gradient: _gradient(banner.gradient))),
      if (!isImage) Positioned(right: -14, top: -22, child: Icon(_icon(banner.icon), size: 124, color: Colors.white.withOpacity(0.14))),
      if (isImage && hasText)
        const DecoratedBox(decoration: BoxDecoration(gradient: LinearGradient(begin: Alignment.centerLeft, end: Alignment.centerRight, colors: [Color(0x99000000), Color(0x00000000)]))),
      if (hasText || (banner.buttonLabel ?? '').isNotEmpty)
        Padding(
          padding: const EdgeInsets.fromLTRB(20, 18, 20, 18),
          child: Column(mainAxisAlignment: MainAxisAlignment.center, crossAxisAlignment: CrossAxisAlignment.start, children: [
            if ((banner.title ?? '').isNotEmpty)
              Text(banner.title!, maxLines: 2, overflow: TextOverflow.ellipsis,
                  style: GoogleFonts.spaceGrotesk(color: Colors.white, fontSize: 20, fontWeight: FontWeight.w700, height: 1.15, letterSpacing: -0.3)),
            if ((banner.subtitle ?? '').isNotEmpty) ...[
              const SizedBox(height: 4),
              Text(banner.subtitle!, maxLines: 2, overflow: TextOverflow.ellipsis,
                  style: GoogleFonts.poppins(color: Colors.white.withOpacity(0.88), fontSize: 12.5, fontWeight: FontWeight.w500)),
            ],
            if ((banner.buttonLabel ?? '').isNotEmpty) ...[
              const SizedBox(height: 10),
              Container(
                padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 7),
                decoration: BoxDecoration(color: Colors.white.withOpacity(0.18), borderRadius: BorderRadius.circular(14), border: Border.all(color: Colors.white.withOpacity(0.28))),
                child: Row(mainAxisSize: MainAxisSize.min, children: [
                  Text(banner.buttonLabel!, style: GoogleFonts.poppins(color: Colors.white, fontSize: 12, fontWeight: FontWeight.w700)),
                  const SizedBox(width: 4),
                  const Icon(Icons.arrow_forward_rounded, color: Colors.white, size: 14),
                ]),
              ),
            ],
          ]),
        ),
      if (banner.dismissible)
        Positioned(
          right: 8, top: 8,
          child: GestureDetector(
            onTap: () => onDismiss(banner),
            child: Container(
              width: 26, height: 26,
              decoration: BoxDecoration(color: Colors.black.withOpacity(0.35), shape: BoxShape.circle),
              child: const Icon(Icons.close_rounded, color: Colors.white, size: 15),
            ),
          ),
        ),
    ]);

    return Container(
      decoration: BoxDecoration(
        borderRadius: BorderRadius.circular(26),
        boxShadow: [BoxShadow(color: Colors.black.withOpacity(0.25), blurRadius: 24, offset: const Offset(0, 10), spreadRadius: -6)],
      ),
      child: ClipRRect(
        borderRadius: BorderRadius.circular(26),
        child: Material(
          color: Colors.transparent,
          child: InkWell(
            onTap: banner.hasAction && onTap != null ? () { HapticFeedback.selectionClick(); onTap!(banner); } : null,
            child: content,
          ),
        ),
      ),
    );
  }
}
