import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';
import 'package:intl/intl.dart';
import 'package:gymxbook/core/widgets/ui.dart';
import 'package:gymxbook/features/enquiries/models/enquiry.dart';

/// Small helpers shared by the enquiry screens.
class EnquiryFmt {
  static String date(DateTime? d) => d == null ? '—' : DateFormat('d MMM yyyy').format(d);
  static String dateTime(DateTime? d) => d == null ? '—' : DateFormat('d MMM, h:mm a').format(d);
  static String ymd(DateTime d) => DateFormat('yyyy-MM-dd').format(d);
  static String ymdHm(DateTime d) => DateFormat('yyyy-MM-dd HH:mm:ss').format(d);

  /// "Today", "Tomorrow", "Yesterday", "in 3 days", "4 days ago", or a date.
  static String relativeDay(DateTime d) {
    final now = DateTime.now();
    final today = DateTime(now.year, now.month, now.day);
    final day = DateTime(d.year, d.month, d.day);
    final diff = day.difference(today).inDays;
    if (diff == 0) return 'Today';
    if (diff == 1) return 'Tomorrow';
    if (diff == -1) return 'Yesterday';
    if (diff > 1 && diff <= 7) return 'in $diff days';
    if (diff < -1 && diff >= -7) return '${-diff} days ago';
    return DateFormat('d MMM').format(d);
  }

  static String timeAgo(DateTime? d) {
    if (d == null) return '';
    final diff = DateTime.now().difference(d);
    if (diff.inMinutes < 1) return 'just now';
    if (diff.inMinutes < 60) return '${diff.inMinutes}m ago';
    if (diff.inHours < 24) return '${diff.inHours}h ago';
    if (diff.inDays < 7) return '${diff.inDays}d ago';
    return DateFormat('d MMM').format(d);
  }

  static String money(double? v) {
    if (v == null) return '—';
    return '₹${NumberFormat('#,##,##0').format(v)}';
  }
}

/// Rounded selectable chip used in filters and forms.
class FilterPill extends StatelessWidget {
  final String label;
  final bool selected;
  final VoidCallback onTap;
  final IconData? icon;
  final Color? color;
  const FilterPill({super.key, required this.label, required this.selected, required this.onTap, this.icon, this.color});

  @override
  Widget build(BuildContext context) {
    final t = context.tokens;
    final c = color ?? AppTheme.brand;
    return Material(
      color: selected ? c : t.surface,
      borderRadius: BorderRadius.circular(20),
      child: InkWell(
        borderRadius: BorderRadius.circular(20),
        onTap: onTap,
        child: AnimatedContainer(
          duration: const Duration(milliseconds: 180),
          padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 9),
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(20),
            border: Border.all(color: selected ? c : t.border),
          ),
          child: Row(mainAxisSize: MainAxisSize.min, children: [
            if (icon != null) ...[
              Icon(icon, size: 14, color: selected ? Colors.white : (color ?? t.textSecondary)),
              const SizedBox(width: 6),
            ],
            Text(label, style: GoogleFonts.poppins(fontSize: 12.5, fontWeight: FontWeight.w600, color: selected ? Colors.white : t.textSecondary)),
          ]),
        ),
      ),
    );
  }
}

/// "Follow-up: Today 5:30 PM" / "Overdue by 3 days" / "No follow-up set".
class FollowupDueLabel extends StatelessWidget {
  final Enquiry enquiry;
  final bool large;
  const FollowupDueLabel({super.key, required this.enquiry, this.large = false});

  @override
  Widget build(BuildContext context) {
    final t = context.tokens;
    final e = enquiry;
    final fs = large ? 13.5 : 12.0;

    if (e.isConverted) {
      return _line(Icons.verified_rounded, 'Joined ${e.convertedAt != null ? EnquiryFmt.relativeDay(e.convertedAt!) : ''}', AppTheme.success, fs);
    }
    if (e.isLost) {
      final reason = e.lostReason != null ? (EnquiryCatalog.lostReasons[e.lostReason!] ?? e.lostReason!) : 'Lost';
      return _line(Icons.cancel_rounded, reason, AppTheme.danger, fs);
    }
    final d = e.nextFollowUpAt;
    if (d == null) {
      return _line(Icons.event_busy_rounded, 'No follow-up set', t.textTertiary, fs);
    }
    if (e.isOverdue) {
      final days = DateTime.now().difference(d).inDays;
      return _line(Icons.alarm_rounded, days <= 0 ? 'Overdue · ${DateFormat('h:mm a').format(d)}' : 'Overdue by $days ${days == 1 ? 'day' : 'days'}', AppTheme.danger, fs, bold: true);
    }
    if (e.isDueToday) {
      return _line(Icons.today_rounded, 'Today · ${DateFormat('h:mm a').format(d)}', AppTheme.warning, fs, bold: true);
    }
    return _line(Icons.event_rounded, '${EnquiryFmt.relativeDay(d)} · ${DateFormat('h:mm a').format(d)}', t.textSecondary, fs);
  }

  Widget _line(IconData icon, String text, Color color, double fs, {bool bold = false}) {
    return Row(mainAxisSize: MainAxisSize.min, children: [
      Icon(icon, size: fs + 2, color: color),
      const SizedBox(width: 5),
      Flexible(child: Text(text, maxLines: 1, overflow: TextOverflow.ellipsis, style: GoogleFonts.poppins(fontSize: fs, fontWeight: bold ? FontWeight.w700 : FontWeight.w600, color: color))),
    ]);
  }
}

/// Section title inside forms/detail.
class FormSectionTitle extends StatelessWidget {
  final String title;
  final IconData icon;
  const FormSectionTitle(this.title, {super.key, required this.icon});

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 12),
      child: Row(children: [
        Container(
          width: 30, height: 30,
          decoration: BoxDecoration(color: AppTheme.brand.withOpacity(0.12), borderRadius: BorderRadius.circular(9)),
          child: Icon(icon, size: 16, color: AppTheme.brand),
        ),
        const SizedBox(width: 10),
        Text(title, style: context.typo.titleMedium?.copyWith(fontWeight: FontWeight.w700)),
      ]),
    );
  }
}

/// Segmented chip selector used for priority / gender / type inputs.
class ChipSelector<T> extends StatelessWidget {
  final Map<T, String> items;
  final T? value;
  final ValueChanged<T?> onChanged;
  final Color Function(T)? colorOf;
  final IconData Function(T)? iconOf;
  final bool allowClear;
  const ChipSelector({super.key, required this.items, required this.value, required this.onChanged, this.colorOf, this.iconOf, this.allowClear = false});

  @override
  Widget build(BuildContext context) {
    return Wrap(spacing: 8, runSpacing: 8, children: [
      for (final e in items.entries)
        FilterPill(
          label: e.value,
          selected: value == e.key,
          icon: iconOf?.call(e.key),
          color: colorOf?.call(e.key),
          onTap: () => onChanged(allowClear && value == e.key ? null : e.key),
        ),
    ]);
  }
}

/// Tappable field that looks like an input and opens a date/time picker.
class PickerField extends StatelessWidget {
  final String label;
  final IconData icon;
  final String value;
  final VoidCallback onTap;
  final VoidCallback? onClear;
  const PickerField({super.key, required this.label, required this.icon, required this.value, required this.onTap, this.onClear});

  @override
  Widget build(BuildContext context) {
    return InkWell(
      borderRadius: BorderRadius.circular(14),
      onTap: onTap,
      child: InputDecorator(
        decoration: InputDecoration(
          labelText: label,
          prefixIcon: Icon(icon),
          suffixIcon: onClear != null && value.isNotEmpty && value != 'Select'
              ? IconButton(icon: const Icon(Icons.close_rounded, size: 18), onPressed: onClear)
              : const Icon(Icons.keyboard_arrow_down_rounded),
        ),
        child: Text(value, style: context.typo.bodyLarge),
      ),
    );
  }
}

/// Key-value row used on the detail screen.
class InfoRow extends StatelessWidget {
  final IconData icon;
  final String label;
  final String value;
  final Color? valueColor;
  final VoidCallback? onTap;
  const InfoRow({super.key, required this.icon, required this.label, required this.value, this.valueColor, this.onTap});

  @override
  Widget build(BuildContext context) {
    final t = context.tokens;
    final row = Padding(
      padding: const EdgeInsets.symmetric(vertical: 10),
      child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Padding(padding: const EdgeInsets.only(top: 1), child: Icon(icon, size: 17, color: t.textTertiary)),
        const SizedBox(width: 12),
        SizedBox(width: 100, child: Padding(padding: const EdgeInsets.only(top: 2, right: 8), child: Text(label, style: context.typo.bodySmall?.copyWith(color: t.textTertiary, fontWeight: FontWeight.w600)))),
        Expanded(child: Text(value, style: context.typo.bodyMedium?.copyWith(fontWeight: FontWeight.w600, color: valueColor ?? t.text, height: 1.4))),
        if (onTap != null) Icon(Icons.chevron_right_rounded, size: 18, color: t.textTertiary),
      ]),
    );
    if (onTap == null) return row;
    return InkWell(onTap: onTap, borderRadius: BorderRadius.circular(10), child: row);
  }
}
