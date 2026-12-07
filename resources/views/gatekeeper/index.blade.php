@extends('adminlte::page')

@section('title', 'Gatekeepers')

@section('content_header')
    <h1>Gatekeepers</h1>
@stop

@section('content')
@include('shared.alerts')

<div class="card card-outline card-success">
	<div class="card-header">
	<a class="btn btn-primary" href="/gatekeepers/create" role="button">Add Gatekeeper</a>
		<div class="card-tools">

	    </div>
	</div>

	<div class="card-body">
                <table class="table table-striped" id="data-table">
                        <thead><tr>
                                <th>Name</th>
                                <th>Type</th>
                                <th>Last Seen</th>
                                <th>Team</th>
                                <th>Authorizations</th>
                                <th>Actions</th>
                        </tr></thead>
                        <tbody>
                                @foreach($gatekeepers as $gatekeeper)
                                        @include('gatekeeper.list-row')
                                @endforeach
                        </tbody>
                </table>
	</div>
</div>

@if($disabled->isNotEmpty())
<div class="card card-outline card-secondary collapsed-card">
	<div class="card-header">
		<h3 class="card-title">Disabled ({{ $disabled->count() }})</h3>
		<div class="card-tools">
			<button type="button" class="btn btn-tool" data-card-widget="collapse" title="Show or hide"><i class="fas fa-plus"></i></button>
		</div>
	</div>
	<div class="card-body">
		<p>These gatekeepers are out of use: they don't sync and members don't see them. Their history is kept. Edit one to enable it again.</p>
                <table class="table table-striped">
                        <thead><tr>
                                <th>Name</th>
                                <th>Type</th>
                                <th>Last Seen</th>
                                <th>Team</th>
                                <th>Authorizations</th>
                                <th>Actions</th>
                        </tr></thead>
                        <tbody>
                                @foreach($disabled as $gatekeeper)
                                        @include('gatekeeper.list-row')
                                @endforeach
                        </tbody>
                </table>
	</div>
</div>
@endif
@stop

@section('css')
    <link rel="stylesheet" href="/css/kos.css">
@stop

@section('js')
<script>
	$(document).ready(function () {
		$('#data-table').dataTable({
			ordering: false,
			pagingType: "simple_numbers",
                        iDisplayLength: {{ config('kwartzlabos.results_per_page.default') }},
			"language": {
				"emptyTable": "No gatekeepers."
			}
		});
	});
</script>
@stop
