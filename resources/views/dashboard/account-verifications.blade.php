@extends('layouts.dashboard')
@section('title','Account Verification Center')
@section('content')
<div class="container inner-page user-manager-v2">
  <div class="page-intro user-manager-header">
    <div><h1>Account Verification Center</h1>
      <p>Review accounts, monitor verification decisions and identify cases that need attention.</p>
    </div>
    @if(auth()->user()->role==='super_admin')
      <a href="{{ route('dashboard.users') }}" class="btn subtle">User Manager</a>
    @endif
  </div>
  <nav class="panel" aria-label="Verification Center sections">
    <div class="panel-head user-manager-heading-actions">
      @foreach($tabs as $key=>$label)
        <a href="{{ route('dashboard.account-verifications.index',['tab'=>$key]) }}" class="btn {{ $tab===$key?'primary':'subtle' }}" @if($tab===$key) aria-current="page" @endif>{{ $label }}</a>
      @endforeach
    </div>
  </nav>
  <div class="user-manager-two-cols">
    <section class="panel">
      <div class="panel-head"><h2>Account review overview</h2><span class="count">{{ $metrics['total'] }} accounts</span></div>
      <dl class="user-manager-definition">
        <div><dt>Not reviewed</dt><dd><a href="{{ route('dashboard.account-verifications.index',['status'=>'unreviewed']) }}">{{ $metrics['unreviewed'] }}</a></dd></div>
        <div><dt>Manually verified</dt><dd><a href="{{ route('dashboard.account-verifications.index',['status'=>'verified']) }}">{{ $metrics['verified'] }}</a></dd></div>
        <div><dt>Revoked</dt><dd><a href="{{ route('dashboard.account-verifications.index',['status'=>'revoked']) }}">{{ $metrics['revoked'] }}</a></dd></div>
      </dl>
    </section>
    <section class="panel">
      <div class="panel-head"><h2>Needs attention</h2></div>
      <dl class="user-manager-definition">
        <div><dt>Active, awaiting manual review</dt><dd><a href="{{ route('dashboard.account-verifications.index',['queue'=>'awaiting']) }}">{{ $metrics['ready'] }}</a></dd></div>
        <div><dt>Unconfirmed email (separate)</dt><dd><a href="{{ route('dashboard.account-verifications.index',['email'=>'unconfirmed']) }}">{{ $metrics['unconfirmed'] }}</a></dd></div>
        <div><dt>Manual reviews at least 90 days old</dt><dd><a href="{{ route('dashboard.account-verifications.index',['queue'=>'older','sort'=>'review_oldest']) }}">{{ $metrics['older'] }}</a></dd></div>
        <div><dt>Review record inconsistencies</dt><dd><a href="{{ route('dashboard.account-verifications.index',['queue'=>'inconsistent']) }}">{{ $metrics['inconsistent'] }}</a></dd></div>
      </dl>
      <p class="hint">Review age is advisory, not an automatic expiry or decision. Counts cover accounts within your review permissions.</p>
    </section>
  </div>
  @if($tab==='queue')
    <section class="panel">
      <div class="panel-head user-manager-toolbar">
        <h2>Review queue <span class="count">{{ $users->total() }}</span></h2>
      </div>
      <form class="user-manager-filters" method="get" action="{{ route('dashboard.account-verifications.index') }}" aria-label="Review queue filters">
        <input type="hidden" name="tab" value="queue">
        <input name="search" type="search" value="{{ $search }}" placeholder="Search name, email, username or public ID" maxlength="120" aria-label="Search accounts">
        <select name="status" aria-label="Manual verification status">
          <option value="">All review statuses</option>
          @foreach($statuses as $value=>$label)
            <option value="{{ $value }}" @selected($status===$value)>{{ $label }}</option>
          @endforeach
        </select>
        <select name="role" aria-label="Account role">
          <option value="">All eligible roles</option>
          @foreach($roles as $value)
            <option value="{{ $value }}" @selected($role===$value)>{{ ucwords(str_replace('_',' ',$value)) }}</option>
          @endforeach
        </select>
        <select name="account" aria-label="Account activity">
          <option value="">All account states</option>
          <option value="active" @selected($account==='active')>Active accounts</option>
          <option value="inactive" @selected($account==='inactive')>Inactive accounts</option>
        </select>
        <select name="email" aria-label="Email confirmation">
          <option value="">All email states</option>
          <option value="confirmed" @selected($email==='confirmed')>Email confirmed</option>
          <option value="unconfirmed" @selected($email==='unconfirmed')>Email unconfirmed</option>
        </select>
        <select name="method" aria-label="Verification method">
          <option value="">All review methods</option>
          @foreach($methods as $value=>$label)
            <option value="{{ $value }}" @selected($method===$value)>{{ $label }}</option>
          @endforeach
        </select>
        <select name="queue" aria-label="Review attention">
          <option value="">All cases</option>
          <option value="awaiting" @selected($queue==='awaiting')>Awaiting review</option>
          <option value="older" @selected($queue==='older')>Review at least 90 days old</option>
          <option value="inconsistent" @selected($queue==='inconsistent')>Record inconsistencies</option>
        </select>
        <select name="sort" aria-label="Sort accounts">
          @foreach(['newest'=>'Newest accounts','oldest'=>'Oldest accounts','review_oldest'=>'Oldest verification','review_newest'=>'Newest verification'] as $value=>$label)
            <option value="{{ $value }}" @selected($sort===$value)>{{ $label }}</option>
          @endforeach
        </select>
        <button class="btn primary compact" type="submit">Apply filters</button>
        <a class="btn subtle compact" href="{{ route('dashboard.account-verifications.index') }}">Reset</a>
      </form>
      <div class="table-scroll">
        <table class="data-table user-manager-table">
          <thead><tr><th>Public ID</th><th>User</th><th>Role</th><th>Account</th><th>Manual review</th><th>Email</th><th>Last verified</th><th>Action</th></tr></thead>
          <tbody>
            @forelse($users as $member)
              <tr>
                <td class="mono">{{ $member->public_id }}</td>
                <td><strong>{{ $member->name }}</strong><small class="user-manager-small">{{ $member->email }}</small></td>
                <td>{{ ucwords(str_replace('_',' ',$member->role)) }}</td>
                <td>{{ ucfirst($member->account_status) }}</td>
                <td><span class="user-manager-status user-manager-status--{{ $member->account_review_status }}">{{ $statuses[$member->account_review_status]??'Unknown' }}</span></td>
                <td>{{ $member->email_verified_at?'Confirmed':'Unconfirmed' }}</td>
                <td>{{ $member->account_verified_at?->format('d M Y')??'—' }}
                  @if($member->account_review_status==='verified' && $member->account_verified_at && $member->account_verified_at->lte(now()->subDays(90)))
                    <small class="user-manager-small">Review age: 90+ days</small>
                  @endif
                </td>
                <td>
                  @if(\App\Support\ManualAccountReview::canReview(auth()->user(),$member))
                    <a class="btn subtle compact" href="{{ route('dashboard.account-verifications.show',$member) }}">Review</a>
                  @else
                    <span class="hint">Not eligible</span>
                  @endif
                </td>
              </tr>
            @empty
              <tr><td colspan="8" class="empty-cell">No accounts match the selected filters.</td></tr>
            @endforelse
          </tbody>
        </table>
      </div>
      <x-pagination :paginator="$users"/>
    </section>
  @elseif($tab==='history')
    <section class="panel">
      <div class="panel-head"><h2>Decision history <span class="count">{{ $history->total() }}</span></h2></div>
      <form class="user-manager-filters" method="get" action="{{ route('dashboard.account-verifications.index') }}" aria-label="Decision history filters">
        <input type="hidden" name="tab" value="history">
        <input name="search" value="{{ $search }}" type="search" maxlength="120" placeholder="Search account name, email or public ID" aria-label="Search account history">
        <select name="decision" aria-label="Decision">
          <option value="">All decisions</option>
          @foreach($decisions as $value=>$label)
            <option value="{{ $value }}" @selected($decision===$value)>{{ $label }}</option>
          @endforeach
        </select>
        <select name="period" aria-label="History period">
          @foreach([30,90,365] as $days)
            <option value="{{ $days }}" @selected($period===$days)>Last {{ $days }} days</option>
          @endforeach
        </select>
        <button type="submit" class="btn primary compact">Apply filters</button>
        <a class="btn subtle compact" href="{{ route('dashboard.account-verifications.index',['tab'=>'history']) }}">Reset</a>
      </form>
      <div class="table-scroll">
        <table class="data-table">
          <thead><tr><th>Account</th><th>Decision</th><th>Method</th><th>Reviewer</th><th>Date</th><th>Action</th></tr></thead>
          <tbody>
            @forelse($history as $entry)
              <tr>
                <td><strong>{{ $entry->member_name }}</strong><small class="user-manager-small mono">{{ $entry->public_id }}</small></td>
                <td>{{ $decisions[$entry->decision]??ucfirst($entry->decision) }}</td>
                <td>{{ $entry->method ? ($methods[$entry->method]??ucfirst($entry->method)) : '—' }}</td>
                <td>{{ $entry->reviewer_name??'System / Former administrator' }}</td>
                <td>{{ $entry->created_at }}</td>
                <td><a class="btn subtle compact" href="{{ route('dashboard.account-verifications.show',$entry->user_id) }}">Review details</a></td>
              </tr>
            @empty
              <tr><td colspan="6" class="empty-cell">No decisions match the selected period and filters.</td></tr>
            @endforelse
          </tbody>
        </table>
      </div>
      <x-pagination :paginator="$history"/>
      <p class="hint">Internal notes are only shown on the authorized individual review page. The history is read-only.</p>
    </section>
  @elseif($tab==='analytics')
    <section class="panel">
      <div class="panel-head"><h2>Verification activity</h2></div>
      <form class="user-manager-filters" method="get" action="{{ route('dashboard.account-verifications.index') }}">
        <input type="hidden" name="tab" value="analytics">
        <select name="period" aria-label="Analytics period">
          @foreach([30,90,365] as $days)
            <option value="{{ $days }}" @selected($period===$days)>Last {{ $days }} days</option>
          @endforeach
        </select>
        <button class="btn primary compact" type="submit">Apply period</button>
      </form>
      <dl class="user-manager-definition">
        <div><dt>Total recorded decisions</dt><dd>{{ $analytics['total'] }}</dd></div>
        <div><dt>Distinct reviewers</dt><dd>{{ $analytics['reviewers'] }}</dd></div>
        @foreach($decisions as $key=>$label)
          <div><dt>{{ $label }} decisions</dt><dd>{{ $analytics['decisions'][$key]??0 }}</dd></div>
        @endforeach
      </dl>
      <div class="panel-head"><h2>Approval methods</h2></div>
      <div class="table-scroll">
        <table class="data-table">
          <thead><tr><th>Method</th><th>Recorded approvals / renewals</th></tr></thead>
          <tbody>
            @forelse($analytics['methods'] as $entry)
              <tr><td>{{ $methods[$entry->method]??($entry->method??'Unknown') }}</td><td>{{ $entry->total }}</td></tr>
            @empty
              <tr><td colspan="2" class="empty-cell">No approvals or renewals recorded in this period.</td></tr>
            @endforelse
          </tbody>
        </table>
      </div>
      <p class="hint">The activity figures count decisions, not unique users; a renewed approval may count more than once.</p>
    </section>
  @else
    <section class="panel">
      <div class="panel-head"><h2>Review standards &amp; safeguards</h2></div>
      <dl class="user-manager-definition">
        <div><dt>Manual account review</dt><dd>Confirms only the account checks documented by an authorized reviewer. It is not legal identity proofing.</dd></div>
        <div><dt>Email confirmation</dt><dd>Separate proof of control of an email address. Approving a manual review never confirms email.</dd></div>
        <div><dt>Professional badges</dt><dd>Identity Verified, Pro Verified and Skill Certified remain independent from manual account review.</dd></div>
        <div><dt>Decision requirements</dt><dd>Confirm account eligibility, corroborate relevant evidence and document the method and reason before approving or revoking.</dd></div>
        <div><dt>Evidence privacy</dt><dd>Use an appropriate internal case reference. Do not paste ID numbers, identity documents, passwords, authentication codes or payment details into notes.</dd></div>
        <div><dt>Re-review</dt><dd>Older reviews and inconsistent records should receive human attention; A reviewer can renew an existing verified review. This center never automatically approves, renews, revokes or expires a review.</dd></div>
        <div><dt>Separation of duties</dt><dd>Self-review is blocked. Ordinary administrators may review customers, subscribers and freelancers only.</dd></div>
        <div><dt>Audit trail</dt><dd>Approval, renewal, revocation and invalidation decisions are recorded. Individual notes are restricted to authorized administrators.</dd></div>
      </dl>
    </section>
  @endif
  <p class="hint">Account review is separate from email confirmation, government ID verification and professional badges.</p>
</div>
@endsection
