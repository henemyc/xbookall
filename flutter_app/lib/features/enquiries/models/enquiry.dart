import 'package:flutter/material.dart';
import 'package:gymxbook/core/theme/app_theme.dart';

/// Shared catalogue (mirrors Enquiry::catalog() on the server). The server
/// `/enquiries/meta` endpoint is the source of truth; these are fallbacks so
/// the UI renders labels/colours even before meta has loaded.
class EnquiryCatalog {
  static const Map<String, String> statuses = {
    'new': 'New',
    'contacted': 'Contacted',
    'follow_up': 'Follow-up',
    'trial': 'Trial',
    'negotiation': 'Negotiation',
    'converted': 'Converted',
    'lost': 'Lost',
  };
  static const List<String> openStatuses = ['new', 'contacted', 'follow_up', 'trial', 'negotiation'];

  static const Map<String, String> sources = {
    'walk_in': 'Walk-in',
    'call': 'Phone call',
    'whatsapp': 'WhatsApp',
    'instagram': 'Instagram',
    'facebook': 'Facebook',
    'google': 'Google / Maps',
    'referral': 'Referral',
    'website': 'Website',
    'justdial': 'JustDial',
    'other': 'Other',
  };

  static const Map<String, String> priorities = {'hot': 'Hot', 'warm': 'Warm', 'cold': 'Cold'};

  static const Map<String, String> lostReasons = {
    'price': 'Price too high',
    'distance': 'Location / distance',
    'joined_other': 'Joined another gym',
    'not_interested': 'Not interested',
    'no_response': 'No response',
    'timing': 'Timing not suitable',
    'other': 'Other',
  };

  static const Map<String, String> followupTypes = {
    'call': 'Call',
    'whatsapp': 'WhatsApp',
    'visit': 'Gym visit',
    'email': 'Email',
    'note': 'Note',
  };

  static const Map<String, String> followupOutcomes = {
    'interested': 'Interested',
    'call_back': 'Asked to call back',
    'not_reachable': 'Not reachable',
    'visited': 'Visited gym',
    'trial_booked': 'Trial booked',
    'negotiating': 'Negotiating price',
    'not_interested': 'Not interested',
  };

  static Color statusColor(String status) {
    switch (status) {
      case 'new':
        return AppTheme.info;
      case 'contacted':
        return const Color(0xFF06B6D4);
      case 'follow_up':
        return AppTheme.warning;
      case 'trial':
        return const Color(0xFF8B5CF6);
      case 'negotiation':
        return AppTheme.brand;
      case 'converted':
        return AppTheme.success;
      case 'lost':
        return AppTheme.danger;
      default:
        return AppTheme.info;
    }
  }

  static IconData statusIcon(String status) {
    switch (status) {
      case 'new':
        return Icons.fiber_new_rounded;
      case 'contacted':
        return Icons.phone_in_talk_rounded;
      case 'follow_up':
        return Icons.event_repeat_rounded;
      case 'trial':
        return Icons.fitness_center_rounded;
      case 'negotiation':
        return Icons.handshake_rounded;
      case 'converted':
        return Icons.verified_rounded;
      case 'lost':
        return Icons.cancel_rounded;
      default:
        return Icons.circle;
    }
  }

  static Color priorityColor(String p) {
    switch (p) {
      case 'hot':
        return AppTheme.danger;
      case 'warm':
        return AppTheme.warning;
      default:
        return AppTheme.info;
    }
  }

  static IconData priorityIcon(String p) {
    switch (p) {
      case 'hot':
        return Icons.local_fire_department_rounded;
      case 'warm':
        return Icons.wb_sunny_rounded;
      default:
        return Icons.ac_unit_rounded;
    }
  }

  static IconData sourceIcon(String s) {
    switch (s) {
      case 'walk_in':
        return Icons.directions_walk_rounded;
      case 'call':
        return Icons.call_rounded;
      case 'whatsapp':
        return Icons.chat_rounded;
      case 'instagram':
        return Icons.camera_alt_rounded;
      case 'facebook':
        return Icons.facebook_rounded;
      case 'google':
        return Icons.travel_explore_rounded;
      case 'referral':
        return Icons.group_add_rounded;
      case 'website':
        return Icons.language_rounded;
      case 'justdial':
        return Icons.contact_phone_rounded;
      default:
        return Icons.more_horiz_rounded;
    }
  }

  static IconData followupTypeIcon(String t) {
    switch (t) {
      case 'call':
        return Icons.call_rounded;
      case 'whatsapp':
        return Icons.chat_rounded;
      case 'visit':
        return Icons.storefront_rounded;
      case 'email':
        return Icons.mail_rounded;
      default:
        return Icons.sticky_note_2_rounded;
    }
  }
}

int? _toInt(dynamic v) {
  if (v == null) return null;
  if (v is int) return v;
  if (v is double) return v.toInt();
  return int.tryParse(v.toString());
}

double? _toDouble(dynamic v) {
  if (v == null) return null;
  if (v is num) return v.toDouble();
  return double.tryParse(v.toString());
}

DateTime? _toDate(dynamic v) {
  if (v == null) return null;
  final s = v.toString();
  if (s.isEmpty) return null;
  return DateTime.tryParse(s)?.toLocal();
}

String? _toStr(dynamic v) {
  if (v == null) return null;
  final s = v.toString();
  return s.isEmpty ? null : s;
}

class EnquiryFollowup {
  final int id;
  final String type;
  final String? outcome;
  final String? remark;
  final DateTime? nextFollowUpAt;
  final String? statusAfter;
  final String? creatorName;
  final DateTime? createdAt;
  final String typeLabel;
  final String? outcomeLabel;

  const EnquiryFollowup({
    required this.id,
    required this.type,
    this.outcome,
    this.remark,
    this.nextFollowUpAt,
    this.statusAfter,
    this.creatorName,
    this.createdAt,
    required this.typeLabel,
    this.outcomeLabel,
  });

  factory EnquiryFollowup.fromJson(Map<String, dynamic> j) {
    final creator = j['creator'];
    final type = (j['type'] ?? 'note').toString();
    final outcome = _toStr(j['outcome']);
    return EnquiryFollowup(
      id: _toInt(j['id']) ?? 0,
      type: type,
      outcome: outcome,
      remark: _toStr(j['remark']),
      nextFollowUpAt: _toDate(j['next_follow_up_at']),
      statusAfter: _toStr(j['status_after']),
      creatorName: creator is Map ? _toStr(creator['name']) : null,
      createdAt: _toDate(j['created_at']),
      typeLabel: _toStr(j['type_label']) ?? EnquiryCatalog.followupTypes[type] ?? type,
      outcomeLabel: _toStr(j['outcome_label']) ?? (outcome != null ? EnquiryCatalog.followupOutcomes[outcome] : null),
    );
  }
}

class Enquiry {
  final int id;
  final String name;
  final String phone;
  final String? email;
  final String? gender;
  final int? age;
  final String? address;
  final String? source;
  final String? referredBy;
  final int? interestedPlanId;
  final String? interestedPlanTitle;
  final double? interestedPlanAmount;
  final String? goal;
  final double? budget;
  final DateTime? expectedJoinDate;
  final String? preferredTime;
  final String status;
  final String statusLabel;
  final String priority;
  final DateTime? nextFollowUpAt;
  final DateTime? lastContactedAt;
  final int followupCount;
  final DateTime? trialStart;
  final DateTime? trialEnd;
  final String? lostReason;
  final String? notes;
  final int? assignedTo;
  final String? assigneeName;
  final int? convertedMemberId;
  final String? convertedMemberName;
  final DateTime? convertedAt;
  final DateTime? createdAt;
  final bool isOverdue;
  final int daysInPipeline;
  final List<EnquiryFollowup> followups;

  const Enquiry({
    required this.id,
    required this.name,
    required this.phone,
    this.email,
    this.gender,
    this.age,
    this.address,
    this.source,
    this.referredBy,
    this.interestedPlanId,
    this.interestedPlanTitle,
    this.interestedPlanAmount,
    this.goal,
    this.budget,
    this.expectedJoinDate,
    this.preferredTime,
    required this.status,
    required this.statusLabel,
    required this.priority,
    this.nextFollowUpAt,
    this.lastContactedAt,
    this.followupCount = 0,
    this.trialStart,
    this.trialEnd,
    this.lostReason,
    this.notes,
    this.assignedTo,
    this.assigneeName,
    this.convertedMemberId,
    this.convertedMemberName,
    this.convertedAt,
    this.createdAt,
    this.isOverdue = false,
    this.daysInPipeline = 0,
    this.followups = const [],
  });

  bool get isOpen => EnquiryCatalog.openStatuses.contains(status);
  bool get isConverted => status == 'converted';
  bool get isLost => status == 'lost';

  Color get statusColor => EnquiryCatalog.statusColor(status);
  Color get priorityColor => EnquiryCatalog.priorityColor(priority);
  String get priorityLabel => EnquiryCatalog.priorities[priority] ?? priority;
  String get sourceLabel => source == null ? '—' : (EnquiryCatalog.sources[source!] ?? source!);

  bool get isDueToday {
    final d = nextFollowUpAt;
    if (d == null || !isOpen) return false;
    final now = DateTime.now();
    return d.year == now.year && d.month == now.month && d.day == now.day;
  }

  String get whatsappLink => 'https://wa.me/91${phone.replaceAll(RegExp(r'\D'), '')}';
  String get callLink => 'tel:+91${phone.replaceAll(RegExp(r'\D'), '')}';

  factory Enquiry.fromJson(Map<String, dynamic> j) {
    final plan = j['interested_plan'];
    final assignee = j['assignee'];
    final member = j['member'];
    final status = (j['status'] ?? 'new').toString();
    final rawFollowups = j['followups'];
    return Enquiry(
      id: _toInt(j['id']) ?? 0,
      name: (j['name'] ?? '').toString(),
      phone: (j['phone'] ?? '').toString(),
      email: _toStr(j['email']),
      gender: _toStr(j['gender']),
      age: _toInt(j['age']),
      address: _toStr(j['address']),
      source: _toStr(j['source']),
      referredBy: _toStr(j['referred_by']),
      interestedPlanId: _toInt(j['interested_plan_id']),
      interestedPlanTitle: plan is Map ? _toStr(plan['title']) : null,
      interestedPlanAmount: plan is Map ? _toDouble(plan['amount']) : null,
      goal: _toStr(j['goal']),
      budget: _toDouble(j['budget']),
      expectedJoinDate: _toDate(j['expected_join_date']),
      preferredTime: _toStr(j['preferred_time']),
      status: status,
      statusLabel: _toStr(j['status_label']) ?? EnquiryCatalog.statuses[status] ?? status,
      priority: (j['priority'] ?? 'warm').toString(),
      nextFollowUpAt: _toDate(j['next_follow_up_at']),
      lastContactedAt: _toDate(j['last_contacted_at']),
      followupCount: _toInt(j['followup_count']) ?? 0,
      trialStart: _toDate(j['trial_start']),
      trialEnd: _toDate(j['trial_end']),
      lostReason: _toStr(j['lost_reason']),
      notes: _toStr(j['notes']),
      assignedTo: _toInt(j['assigned_to']),
      assigneeName: assignee is Map ? _toStr(assignee['name']) : null,
      convertedMemberId: _toInt(j['converted_member_id']),
      convertedMemberName: member is Map ? _toStr(member['name']) : null,
      convertedAt: _toDate(j['converted_at']),
      createdAt: _toDate(j['created_at']),
      isOverdue: j['is_overdue'] == true || j['is_overdue'].toString() == '1',
      daysInPipeline: _toInt(j['days_in_pipeline']) ?? 0,
      followups: rawFollowups is List
          ? rawFollowups.whereType<Map>().map((e) => EnquiryFollowup.fromJson(Map<String, dynamic>.from(e))).toList()
          : const [],
    );
  }
}

class EnquiryStats {
  final int open;
  final int dueToday;
  final int overdue;
  final int noFollowup;
  final int hot;
  final int trialActive;
  final int thisMonth;
  final int convertedMonth;
  final double conversionRate;
  final Map<String, int> byStatus;
  final Map<String, int> bySource;

  const EnquiryStats({
    this.open = 0,
    this.dueToday = 0,
    this.overdue = 0,
    this.noFollowup = 0,
    this.hot = 0,
    this.trialActive = 0,
    this.thisMonth = 0,
    this.convertedMonth = 0,
    this.conversionRate = 0,
    this.byStatus = const {},
    this.bySource = const {},
  });

  static Map<String, int> _intMap(dynamic v) {
    if (v is! Map) return const {};
    return v.map((k, val) => MapEntry(k.toString(), _toInt(val) ?? 0));
  }

  factory EnquiryStats.fromJson(Map<String, dynamic> j) => EnquiryStats(
        open: _toInt(j['open']) ?? 0,
        dueToday: _toInt(j['due_today']) ?? 0,
        overdue: _toInt(j['overdue']) ?? 0,
        noFollowup: _toInt(j['no_followup']) ?? 0,
        hot: _toInt(j['hot']) ?? 0,
        trialActive: _toInt(j['trial_active']) ?? 0,
        thisMonth: _toInt(j['this_month']) ?? 0,
        convertedMonth: _toInt(j['converted_month']) ?? 0,
        conversionRate: _toDouble(j['conversion_rate']) ?? 0,
        byStatus: _intMap(j['by_status']),
        bySource: _intMap(j['by_source_90d']),
      );
}

/// Dropdown data from `/enquiries/meta`.
class EnquiryMeta {
  final Map<String, String> statuses;
  final Map<String, String> sources;
  final Map<String, String> priorities;
  final Map<String, String> lostReasons;
  final Map<String, String> followupTypes;
  final Map<String, String> followupOutcomes;
  final List<Map<String, dynamic>> plans; // {id,title,amount,package}
  final List<Map<String, dynamic>> staff; // {id,name,type}

  const EnquiryMeta({
    this.statuses = EnquiryCatalog.statuses,
    this.sources = EnquiryCatalog.sources,
    this.priorities = EnquiryCatalog.priorities,
    this.lostReasons = EnquiryCatalog.lostReasons,
    this.followupTypes = EnquiryCatalog.followupTypes,
    this.followupOutcomes = EnquiryCatalog.followupOutcomes,
    this.plans = const [],
    this.staff = const [],
  });

  static Map<String, String> _strMap(dynamic v, Map<String, String> fallback) {
    if (v is! Map || v.isEmpty) return fallback;
    return v.map((k, val) => MapEntry(k.toString(), val.toString()));
  }

  static List<Map<String, dynamic>> _listOfMaps(dynamic v) {
    if (v is! List) return const [];
    return v.whereType<Map>().map((e) => Map<String, dynamic>.from(e)).toList();
  }

  factory EnquiryMeta.fromJson(Map<String, dynamic> j) {
    final catalog = j['catalog'] is Map ? Map<String, dynamic>.from(j['catalog']) : <String, dynamic>{};
    return EnquiryMeta(
      statuses: _strMap(catalog['statuses'], EnquiryCatalog.statuses),
      sources: _strMap(catalog['sources'], EnquiryCatalog.sources),
      priorities: _strMap(catalog['priorities'], EnquiryCatalog.priorities),
      lostReasons: _strMap(catalog['lost_reasons'], EnquiryCatalog.lostReasons),
      followupTypes: _strMap(catalog['followup_types'], EnquiryCatalog.followupTypes),
      followupOutcomes: _strMap(catalog['followup_outcomes'], EnquiryCatalog.followupOutcomes),
      plans: _listOfMaps(j['plans']),
      staff: _listOfMaps(j['staff']),
    );
  }
}
