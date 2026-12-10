import 'package:flutter/material.dart';

/// Vector plan emblem — no image assets. A soft gradient disc with a tier icon
/// and a thin ring in the tier colour. Used on the plan list and detail pages.
class TierEmblem extends StatelessWidget {
  final String code; // bronze | silver | gold
  final double size;
  const TierEmblem({super.key, required this.code, this.size = 56});

  static Color colorFor(String code) {
    switch (code.toLowerCase()) {
      case 'silver':
        return const Color(0xFF2563EB);
      case 'gold':
        return const Color(0xFFD97706);
      default:
        return const Color(0xFFB45309);
    }
  }

  static IconData iconFor(String code) {
    switch (code.toLowerCase()) {
      case 'silver':
        return Icons.auto_awesome_rounded;
      case 'gold':
        return Icons.workspace_premium_rounded;
      default:
        return Icons.shield_rounded;
    }
  }

  @override
  Widget build(BuildContext context) {
    final c = colorFor(code);
    return Container(
      width: size,
      height: size,
      decoration: BoxDecoration(
        shape: BoxShape.circle,
        gradient: LinearGradient(begin: Alignment.topLeft, end: Alignment.bottomRight, colors: [c.withOpacity(.22), c.withOpacity(.06)]),
        border: Border.all(color: c.withOpacity(.35), width: 1.5),
      ),
      child: Icon(iconFor(code), color: c, size: size * .46),
    );
  }
}
