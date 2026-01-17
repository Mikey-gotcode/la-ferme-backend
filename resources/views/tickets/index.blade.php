<!DOCTYPE html>
<html>
<head>
    <title>Tickets</title>
</head>
<body>
    <h1>Tickets</h1>
    <table border="1" cellpadding="6">
        <thead>
            <tr>
                <th>ID</th>
                <th>Ticket #</th>
                <th>Price</th>
                <th>Status</th>
                <th>QR</th>
            </tr>
        </thead>
        <tbody>
        @foreach($tickets as $ticket)
            <tr>
                <td>{{ $ticket->id }}</td>
                <td>{{ $ticket->ticket_number }}</td>
                <td>{{ $ticket->price }}</td>
                <td>{{ $ticket->status }}</td>
                <td>
                    <img src="data:image/svg+xml;base64,{{ $ticket->qr_code }}" width="80" />
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
</body>
</html>
