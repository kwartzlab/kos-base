                                        <tr>
                                                <td>{{ $gatekeeper->name }}</td>
                                                <td>
                                                @if($gatekeeper->type == 'doorway')<span class="badge badge-primary">Doorway</span>
                                                @elseif($gatekeeper->type == 'lockout')<span class="badge badge-primary">Tool Lockout</span>
                                                @elseif($gatekeeper->type == 'training')<span class="badge badge-primary">Training Module</span>
                                                @endif
                                                @if($gatekeeper->status == 'enabled')<span class="badge badge-success">Enabled</span>
                                                @else
                                                <span class="badge badge-danger">Disabled</span> @endif

                                                <?php /* @if($gatekeeper->is_default == 1)<span class="badge badge-warning">Default</span>@endif */ ?>

                                                </td>
                                                <td>@if ($gatekeeper->last_seen != NULL) {{ $gatekeeper->last_seen->diffForHumans() }} @else Never @endif</td>
                                                <td>@php($team = $gatekeeper->team()->first()) @if ($team != NULL) <a href="/teams/{{ $team->id }}" title="View Team"><span class="badge badge-warning badge-team">{{ $team->name  }}</span></a> @endif</td>
                                                <td>
                                                        @if($gatekeeper->is_default == 1)
                                                        All Users
                                                        @else
                                                        {{ $gatekeeper->count_authorizations() }}
                                                        @endif
                                                </td>

                                                <td class="col-action">
                                                <a class="btn btn-primary btn-sm" href="/gatekeepers/{{ $gatekeeper->id }}/dashboard" role="button"><i class="fas fa-cog"></i>Manage</a>
                                                <a class="btn btn-primary btn-sm" href="/gatekeepers/{{ $gatekeeper->id }}/edit" role="button"><i class="fas fa-edit"></i>&nbsp;&nbsp;Edit</a>
                                                </td>
                                        </tr>
