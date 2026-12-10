import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:gymxbook/core/api/api_client.dart';
import 'package:gymxbook/features/auth/providers/auth_provider.dart';
import 'package:gymxbook/features/enquiries/models/enquiry.dart';

final enquiriesProvider = StateNotifierProvider<EnquiriesNotifier, EnquiriesState>((ref) {
  final api = ref.watch(apiClientProvider);
  return EnquiriesNotifier(api);
});

/// Cached dropdown metadata (plans, staff, catalogues). Cheap to re-fetch,
/// so we simply invalidate when a screen needs fresh data.
final enquiryMetaProvider = FutureProvider<EnquiryMeta>((ref) async {
  final api = ref.watch(apiClientProvider);
  try {
    final res = await api.getEnquiryMeta();
    return EnquiryMeta.fromJson(res);
  } catch (_) {
    return const EnquiryMeta();
  }
});

/// Human readable message from a Dio / generic error.
String enquiryErrorMessage(Object e) {
  try {
    final data = (e as dynamic).response?.data;
    if (data is Map) {
      if (data['error'] != null) return data['error'].toString();
      if (data['message'] != null) return data['message'].toString();
      final errors = data['errors'];
      if (errors is Map && errors.isNotEmpty) {
        final first = errors.values.first;
        if (first is List && first.isNotEmpty) return first.first.toString();
        return first.toString();
      }
    }
    final err = (e as dynamic).error;
    if (err is String && err.isNotEmpty) return err;
  } catch (_) {}
  final msg = e.toString();
  if (msg.contains('SocketException') || msg.contains('connection')) return 'No internet. Check connection.';
  return 'Something went wrong. Please try again.';
}

class EnquiriesState {
  final bool isLoading;
  final bool isLoadingMore;
  final bool statsLoading;
  final List<Enquiry> enquiries;
  final EnquiryStats stats;
  final String? error;

  // Filters
  final String search;
  final String status; // '' = all open (server default)… we send explicit value
  final String due; // '', today, overdue, upcoming, none
  final String priority;
  final String source;
  final String sort; // followup | recent | name
  final int? assignedTo;

  final int page;
  final int lastPage;
  final int total;

  const EnquiriesState({
    this.isLoading = false,
    this.isLoadingMore = false,
    this.statsLoading = false,
    this.enquiries = const [],
    this.stats = const EnquiryStats(),
    this.error,
    this.search = '',
    this.status = 'open',
    this.due = '',
    this.priority = '',
    this.source = '',
    this.sort = 'followup',
    this.assignedTo,
    this.page = 1,
    this.lastPage = 1,
    this.total = 0,
  });

  bool get hasMore => page < lastPage;

  int get activeFilterCount {
    var n = 0;
    if (status != 'open') n++;
    if (due.isNotEmpty) n++;
    if (priority.isNotEmpty) n++;
    if (source.isNotEmpty) n++;
    if (assignedTo != null) n++;
    if (sort != 'followup') n++;
    return n;
  }

  EnquiriesState copyWith({
    bool? isLoading,
    bool? isLoadingMore,
    bool? statsLoading,
    List<Enquiry>? enquiries,
    EnquiryStats? stats,
    String? error,
    bool clearError = false,
    String? search,
    String? status,
    String? due,
    String? priority,
    String? source,
    String? sort,
    int? assignedTo,
    bool clearAssigned = false,
    int? page,
    int? lastPage,
    int? total,
  }) {
    return EnquiriesState(
      isLoading: isLoading ?? this.isLoading,
      isLoadingMore: isLoadingMore ?? this.isLoadingMore,
      statsLoading: statsLoading ?? this.statsLoading,
      enquiries: enquiries ?? this.enquiries,
      stats: stats ?? this.stats,
      error: clearError ? null : (error ?? this.error),
      search: search ?? this.search,
      status: status ?? this.status,
      due: due ?? this.due,
      priority: priority ?? this.priority,
      source: source ?? this.source,
      sort: sort ?? this.sort,
      assignedTo: clearAssigned ? null : (assignedTo ?? this.assignedTo),
      page: page ?? this.page,
      lastPage: lastPage ?? this.lastPage,
      total: total ?? this.total,
    );
  }
}

class EnquiriesNotifier extends StateNotifier<EnquiriesState> {
  final ApiClient _api;
  EnquiriesNotifier(this._api) : super(const EnquiriesState());

  int _requestSeq = 0;

  /// Reload list from page 1 using current (or overridden) filters.
  Future<void> load({
    String? search,
    String? status,
    String? due,
    String? priority,
    String? source,
    String? sort,
    int? assignedTo,
    bool clearAssigned = false,
    bool silent = false,
  }) async {
    final seq = ++_requestSeq;
    state = state.copyWith(
      isLoading: !silent,
      isLoadingMore: false,
      clearError: true,
      search: search,
      status: status,
      due: due,
      priority: priority,
      source: source,
      sort: sort,
      assignedTo: assignedTo,
      clearAssigned: clearAssigned,
      page: 1,
    );
    try {
      final res = await _api.getEnquiries(
        status: state.status, // 'open' | 'all' | specific status (server semantics)
        due: state.due,
        priority: state.priority,
        source: state.source,
        search: state.search,
        sort: state.sort,
        assignedTo: state.assignedTo,
        page: 1,
      );
      if (seq != _requestSeq) return; // a newer request superseded this one
      final list = (res['enquiries'] as List? ?? [])
          .whereType<Map>()
          .map((e) => Enquiry.fromJson(Map<String, dynamic>.from(e)))
          .toList();
      final pg = res['pagination'] is Map ? Map<String, dynamic>.from(res['pagination']) : <String, dynamic>{};
      state = state.copyWith(
        isLoading: false,
        enquiries: list,
        page: int.tryParse('${pg['current_page'] ?? 1}') ?? 1,
        lastPage: int.tryParse('${pg['last_page'] ?? 1}') ?? 1,
        total: int.tryParse('${pg['total'] ?? list.length}') ?? list.length,
      );
    } catch (e) {
      if (seq != _requestSeq) return;
      state = state.copyWith(isLoading: false, error: enquiryErrorMessage(e));
    }
  }

  Future<void> loadMore() async {
    if (state.isLoading || state.isLoadingMore || !state.hasMore) return;
    state = state.copyWith(isLoadingMore: true);
    final next = state.page + 1;
    try {
      final res = await _api.getEnquiries(
        status: state.status,
        due: state.due,
        priority: state.priority,
        source: state.source,
        search: state.search,
        sort: state.sort,
        assignedTo: state.assignedTo,
        page: next,
      );
      final list = (res['enquiries'] as List? ?? [])
          .whereType<Map>()
          .map((e) => Enquiry.fromJson(Map<String, dynamic>.from(e)))
          .toList();
      final pg = res['pagination'] is Map ? Map<String, dynamic>.from(res['pagination']) : <String, dynamic>{};
      final existing = state.enquiries.map((e) => e.id).toSet();
      state = state.copyWith(
        isLoadingMore: false,
        enquiries: [...state.enquiries, ...list.where((e) => !existing.contains(e.id))],
        page: int.tryParse('${pg['current_page'] ?? next}') ?? next,
        lastPage: int.tryParse('${pg['last_page'] ?? state.lastPage}') ?? state.lastPage,
      );
    } catch (_) {
      state = state.copyWith(isLoadingMore: false);
    }
  }

  Future<void> loadStats() async {
    state = state.copyWith(statsLoading: true);
    try {
      final res = await _api.getEnquiryStats();
      final raw = res['stats'] is Map ? Map<String, dynamic>.from(res['stats']) : res;
      state = state.copyWith(statsLoading: false, stats: EnquiryStats.fromJson(raw));
    } catch (_) {
      state = state.copyWith(statsLoading: false);
    }
  }

  Future<void> refreshAll() => Future.wait([load(silent: true), loadStats()]);

  void resetFilters() {
    load(status: 'open', due: '', priority: '', source: '', sort: 'followup', clearAssigned: true);
  }

  /// Replace a single row after a detail-screen mutation (no full reload).
  void upsert(Enquiry e) {
    final idx = state.enquiries.indexWhere((x) => x.id == e.id);
    if (idx < 0) {
      state = state.copyWith(enquiries: [e, ...state.enquiries], total: state.total + 1);
    } else {
      final copy = [...state.enquiries];
      copy[idx] = e;
      state = state.copyWith(enquiries: copy);
    }
  }

  void remove(int id) {
    state = state.copyWith(
      enquiries: state.enquiries.where((e) => e.id != id).toList(),
      total: state.total > 0 ? state.total - 1 : 0,
    );
  }

  // ---------------------------------------------------------------- mutations

  Enquiry _parse(Map<String, dynamic> res) {
    final raw = res['enquiry'] is Map ? Map<String, dynamic>.from(res['enquiry']) : res;
    return Enquiry.fromJson(raw);
  }

  Future<Enquiry> create(Map<String, dynamic> data) async {
    final e = _parse(await _api.createEnquiry(data));
    upsert(e);
    loadStats();
    return e;
  }

  Future<Enquiry> update(int id, Map<String, dynamic> data) async {
    final e = _parse(await _api.updateEnquiry(id, data));
    upsert(e);
    loadStats();
    return e;
  }

  Future<void> delete(int id) async {
    await _api.deleteEnquiry(id);
    remove(id);
    loadStats();
  }

  Future<Enquiry> fetch(int id) async {
    final e = _parse(await _api.getEnquiry(id));
    upsert(e);
    return e;
  }

  Future<Enquiry> addFollowup(int id, Map<String, dynamic> data) async {
    final e = _parse(await _api.addEnquiryFollowup(id, data));
    upsert(e);
    loadStats();
    return e;
  }

  Future<Enquiry> setStatus(int id, Map<String, dynamic> data) async {
    final e = _parse(await _api.setEnquiryStatus(id, data));
    upsert(e);
    loadStats();
    return e;
  }

  Future<Enquiry> assign(int id, int? userId) async {
    final e = _parse(await _api.assignEnquiry(id, userId));
    upsert(e);
    return e;
  }

  Future<Map<String, dynamic>> convertPrefill(int id) async {
    final res = await _api.getEnquiryConvertPrefill(id);
    return res['prefill'] is Map ? Map<String, dynamic>.from(res['prefill']) : res;
  }

  Future<Enquiry> markConverted(int id, int memberId) async {
    final e = _parse(await _api.markEnquiryConverted(id, memberId));
    upsert(e);
    loadStats();
    return e;
  }
}
