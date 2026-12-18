
@extends('adminlte::page')

@section('title', 'Forms')

@section('content_header')
    <h1>Forms</h1>
@stop

@section('content')
@include('shared.alerts')


<div class="card card-outline card-success">
	<div class="card-header">
	<a class="btn btn-primary" href="/forms/create" role="button">New Form</a>
		<div class="card-tools">

	    </div>
	</div>

	<div class="card-body">
                <table class="table table-striped" id="data-table">
                        <thead><tr>
                                <th>Name</th>
                                <th>Description</th>
                                <th>Status</th>
                                <th>Actions</th>
                        </tr></thead>
                        <tbody>
                                @foreach($forms as $form)
                                        <tr>
                                                <td>{{ $form->name }}</td>
                                                <td>{{ $form->description }}</td>
                                                {{-- the builder saves enabled or disabled; older forms say active --}}
                                                <td>@if($form->status !== 'disabled')<span class="label label-success">Enabled</span>
                                                @else
                                                <span class="label label-danger">Disabled</span>@endif</td>
                                                {{-- forms can't be edited in kOS yet, so there is no Edit link --}}
                                                <td></td>
                                        </tr>

                                @endforeach
                        </tbody>
                </table>
	</div>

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
					"emptyTable": "No forms."
				}
			});
        });
    </script>
@stop
