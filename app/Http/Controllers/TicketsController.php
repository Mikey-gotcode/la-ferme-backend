<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Event;
use App\Models\Ticket;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Log;
use SimpleSoftwareIO\QrCode\Facades\QrCode;
use Illuminate\Support\Facades\File;
use Symfony\Component\HttpFoundation\Response;
use Barryvdh\DomPDF\Facade\Pdf;
//use Illuminate\Support\Facades\Storage;
use ZipArchive;
// ✅ BaconQrCode imports (Svg backend works with v2.0)
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

class TicketsController extends Controller
{
    /**
     * List all tickets
     */
    public function index()
    {
        return response()->json([
            'tickets' => Ticket::latest()->get()->map(function ($t) {
                return [
                    'id'            => $t->id,
                    'event_id'      => $t->event_id,
                    'ticket_number' => $t->ticket_number,
                    'ticket_code'   => $t->ticket_code,
                    'qr_code'       => $t->qr_code,
                    'group_id'=>$t->group_id,
                    'group_size'=>$t->group_size,
                    'quantity_used'=>$t->quantity_used,
                    'status'        => $t->status,
                    'price'         => $t->price,
                    'created_at'    => $t->created_at,
                ];
            })
        ]);
    }

    /**
     * Generate a batch of tickets with QR codes (SVG backend forced)
     */

public function generateBatch(Request $request)
    {
        $response = null;

        try {
            Log::info('Starting ticket batch generation', $request->all());

            $request->validate([
                'event_id' => 'required|exists:events,id',
                'quantity' => 'required|integer|min:1|max:1000',
                'price'    => 'nullable|numeric|min:0'
            ]);

            $event = Event::findOrFail($request->event_id);
            Log::info('Event found', ['event_id' => $event->id]);

            $createdTickets = [];

            $writer = new Writer(
                new ImageRenderer(new RendererStyle(300), new SvgImageBackEnd())
            );

            for ($i = 0; $i < $request->quantity; $i++) {
                $ticketCode   = strtoupper(Str::random(10));
                $ticketNumber = strtoupper(uniqid('TKT'));

                $svg     = $writer->writeString($ticketCode);
                $dataUri = 'data:image/svg+xml;base64,' . base64_encode($svg);

                $ticket = Ticket::create([
                    'event_id'      => $event->id,
                    'ticket_number' => $ticketNumber,
                    'ticket_code'   => $ticketCode,
                    'qr_code'       => $dataUri,
                    'status'        => 'unused',
                    'price'         => $request->price ?? 0,
                    'group_id'      => null, // ✅ Enforce this is null for single tickets
                    'group_size'    => 1,
                ]);

                $createdTickets[] = $ticket;
            }

            $response = response()->json([
                'message' => 'Tickets generated successfully',
                'tickets' => $createdTickets
            ]);

        } catch (\Throwable $e) {
            Log::error('Ticket generation failed', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            $response = response()->json([
                'error'   => 'Ticket generation failed',
                'message' => $e->getMessage()
            ], 500);
        }

        return $response;
    }

    /**
     * Generate group tickets
     */
    public function generateBatchForGroups(Request $request)
{
    try {
        $request->validate([
            'event_id'         => 'required|exists:events,id',
            'group_size'       => 'required|integer|min:1|max:1000',
            'number_of_tickets'=> 'required|integer|min:1|max:1000',
            'price'            => 'nullable|numeric|min:0'
        ]);

        $event           = Event::findOrFail($request->event_id);
        $groupSize       = $request->group_size;
        $numberOfGroups  = $request->number_of_tickets;
        $totalPrice      = $request->price ?? 0;
        $perTicketPrice  = $groupSize > 0 ? ($totalPrice / $groupSize) : 0;

        $allTickets = [];

        $writer = new Writer(
            new ImageRenderer(new RendererStyle(300), new SvgImageBackEnd())
        );

        // Loop through number_of_tickets (groups)
        for ($g = 0; $g < $numberOfGroups; $g++) {
            $groupId = Str::uuid(); // unique UUID per group
            $groupTickets = [];

            // 1. Create a "Main" Group Ticket (Ticket 291 equivalent)
            $mainGroupTicket = Ticket::create([
                'event_id'      => $event->id,
                'ticket_number' => strtoupper(uniqid('TKT')),
                'ticket_code'   => strtoupper(Str::random(10)),
                'qr_code'       => 'Group Ticket', // Placeholder QR until individual ones are sold/issued
                'group_id'      => $groupId,       // Store the group UUID here
                'group_size'    => $groupSize,
                'status'        => 'unused',
                'price'         => $totalPrice,    // Store the total price on the main ticket
                'is_group'      => true,           // Add a flag if you use one
            ]);
            $groupTickets[] = $mainGroupTicket;

            // 2. Generate the individual member tickets
            for ($i = 0; $i < $groupSize; $i++) {
                $ticketCode   = strtoupper(Str::random(10));
                $ticketNumber = strtoupper(uniqid('TKT'));

                $svg     = $writer->writeString($ticketCode);
                $dataUri = 'data:image/svg+xml;base64,' . base64_encode($svg);

                $ticket = Ticket::create([
                    'event_id'      => $event->id,
                    'ticket_number' => $ticketNumber,
                    'ticket_code'   => $ticketCode,
                    'qr_code'       => $dataUri,
                    'group_id'      => $groupId,    // Link to the parent's UUID
                    'group_size'    => $groupSize,  // Redundant but safe
                    'status'        => 'unused',
                    'price'         => $perTicketPrice, // Store per-ticket price
                    // Ensure these member tickets do NOT have is_group=true
                ]);

                $groupTickets[] = $ticket;
            }

            $allTickets[] = [
                'group_id' => $groupId,
                'tickets'  => $groupTickets // Includes main ticket + members
            ];
        }

        return response()->json([
            'message'            => "Generated {$numberOfGroups} groups with {$groupSize} tickets each",
            'number_of_groups'   => $numberOfGroups,
            'group_size'         => $groupSize,
            'total_tickets'      => $numberOfGroups * $groupSize,
            'per_ticket_price'   => $perTicketPrice,
            'groups'             => $allTickets
        ]);

    } catch (\Throwable $e) {
        Log::error('Group ticket generation failed', [
            'error' => $e->getMessage(),
            'trace' => $e->getTraceAsString()
        ]);
        return response()->json([
            'error'   => 'Group ticket generation failed',
            'message' => $e->getMessage()
        ], 500);
    }
}


    /**
     * Mark a group ticket as used
     */
    public function useGroupTicket(Request $request)
    {
        $request->validate([
            'ticket_code' => 'required|string',
        ]);

        $ticket = Ticket::where('ticket_code', $request->ticket_code)->first();

        if (!$ticket) {
            return response()->json(['message' => 'Invalid ticket code.'], 404);
        }

        if (!$ticket->group_id) {
            return response()->json(['message' => 'This is not a group ticket.'], 400);
        }

        if ($ticket->status === 'used' || $ticket->quantity_used >= $ticket->group_size) {
            return response()->json(['message' => 'This group ticket is already fully used.'], 400);
        }

        Ticket::where('group_id', $ticket->group_id)->increment('quantity_used');

        $updatedTicket = Ticket::where('group_id', $ticket->group_id)->first();
        if ($updatedTicket->quantity_used >= $updatedTicket->group_size) {
            Ticket::where('group_id', $ticket->group_id)->update(['status' => 'used']);
        }

        return response()->json([
            'message' => 'Ticket successfully validated and used.',
            'remaining_quantity' => $ticket->group_size - ($updatedTicket->quantity_used),
            'ticket_code' => $ticket->ticket_code,
            'group_id' => $ticket->group_id
        ], 200);
    }



/**
 * Download a single ticket PDF or a ZIP archive for group tickets.
 */
public function download($id)
{
    // Fetch the main ticket. We rely on the `group_id` value on the parent ticket
    // to identify the group UUID, so we don't need to eagerly load members here.
    $ticket = Ticket::findOrFail($id);

    // Helper: generate PNG data URI from identifier
    $makePngDataUri = function (string $value, int $size = 300): string {
        $png = QrCode::format('png')->size($size)->margin(1)->generate($value);
        return 'data:image/png;base64,' . base64_encode($png);
    };

    // Helper: normalize ticket->qr_code to a data URI
    $qrForTicket = function ($t) use ($makePngDataUri) {
        if (!empty($t->qr_code) && is_string($t->qr_code)) {
            if (Str::startsWith($t->qr_code, 'data:')) {
                return $t->qr_code;
            }
            if (Str::contains($t->qr_code, '<svg')) {
                // If storing SVG text, convert to a base64 data URI
                return 'data:image/svg+xml;base64,' . base64_encode($t->qr_code);
            }
        }
        $value = $t->ticket_code ?? $t->ticket_number ?? (string)($t->id ?? Str::uuid());
        return $makePngDataUri($value);
    };

    // Helper: Base64 encode file content for Dompdf stability
    $fileToBase64 = function ($path) {
        if (File::exists($path)) {
            return base64_encode(File::get($path));
        }
        return '';
    };

    // Prepare assets for the PDF view using robust base64 encoding
    $pdfAssets = [
        'bebasNeueFont' => $fileToBase64(public_path('fonts/BebasNeueRegular.ttf')),
        'chickenImage' => $fileToBase64(public_path('storage/images/chicken1.png')),
        'ribsImage' => $fileToBase64(public_path('storage/images/ribs1.png')),
        'onionRingsImage' => $fileToBase64(public_path('storage/images/onionrings1.png')),
        'wedgesImage' => $fileToBase64(public_path('storage/images/wedges.png')),
    ];

    // Decide whether this ticket represents a group, checking if group_id is a UUID string.
    $isGroup = $ticket->is_group ?? (!empty($ticket->group_id));

    if (!$isGroup || empty($ticket->group_id)) {
        // ---------- SINGLE TICKET PDF (Normal behavior) ----------
        $qrDataUri = $qrForTicket($ticket);

        $pdf = PDF::loadView('tickets.pdf_single', [
            'ticket' => $ticket,
            'qrDataUri' => $qrDataUri,
            'pdfAssets' => $pdfAssets,
        ]);

        $filename = 'ticket-' . ($ticket->ticket_number ?? $ticket->ticket_code ?? $ticket->id) . '.pdf';
        return $pdf->download($filename);
    }

    // ---------- GROUP TICKET ZIP (Individual PDFs) ----------

    // 1. Fetch all tickets belonging to the group UUID stored on the main ticket record.
    $groupUuid = $ticket->group_id;

    // Fetch *all* individual tickets that share this group UUID.
    $membersCollection = Ticket::where('group_id', $groupUuid)
        // CRITICAL FIX: Exclude the parent group header ticket (ID 291) from the printable list
        // if its QR code is a placeholder, as this is what's causing the Dompdf image error.
        ->where('qr_code', '!=', 'Group Ticket')
        ->get();

    // Final check for members
    if ($membersCollection->isEmpty()) {
        Log::error('Group ticket has no associated members with the UUID.', ['ticket_id' => $ticket->id, 'group_uuid' => $groupUuid]);
        return response()->json(['error' => 'Group ticket has no associated members to generate PDFs for. The UUID is set but no matching children found.'], 404);
    }

    // Prepare temporary path and filename for ZIP creation
    $tempDir = storage_path('app/temp/tickets');
    if (!File::isDirectory($tempDir)) {
        File::makeDirectory($tempDir, 0755, true);
    }
    // Use the main ticket's code for the ZIP filename
    $zipFilename = "group-ticket-" . ($ticket->ticket_number ?? $ticket->ticket_code ?? $ticket->id) . ".zip";
    $zipPath = $tempDir . '/' . $zipFilename;

    $zip = new \ZipArchive;
    if ($zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) === TRUE) {
        $pdfFileNames = [];

        foreach ($membersCollection as $member) {
            // 1. Generate QR Data URI for the member
            $member->qrDataUri = $qrForTicket($member);

            // 2. Load the SINGLE ticket view for each member
            $pdf = PDF::loadView('tickets.pdf_single', [
                'ticket' => $member,
                'qrDataUri' => $member->qrDataUri,
                'pdfAssets' => $pdfAssets,
            ]);

            // 3. Define the filename for the individual PDF
            $pdfFileName = 'ticket-' . ($member->ticket_number ?? $member->ticket_code ?? $member->id) . '.pdf';

            // 4. Add the PDF content to the zip archive
            $zip->addFromString($pdfFileName, $pdf->output());
            $pdfFileNames[] = $pdfFileName;
        }

        $zip->close();

        // 5. Return the generated ZIP file and clean up
        if (File::exists($zipPath)) {
            Log::info('Successfully generated and zipped ' . count($pdfFileNames) . ' group tickets.', ['zip_path' => $zipPath]);

            // Return the ZIP file download response and delete the temp file
            return response()->download($zipPath)->deleteFileAfterSend(true);
        } else {
            Log::error('ZIP file creation failed for group ticket.', ['ticket_id' => $ticket->id]);
            return response()->json(['error' => 'Failed to finalize ZIP file creation.'], 500);
        }
    } else {
        Log::error('Failed to open ZIP archive for writing.', ['ticket_id' => $ticket->id]);
        return response()->json(['error' => 'Failed to open ZIP archive for writing.'], 500);
    }
}

    public function getTicketsByEvent($eventId)
    {
        $tickets = Ticket::where('event_id', $eventId)->get();

        if ($tickets->isEmpty()) {
            return response()->json(['message' => 'No tickets found for this event'], 404);
        }

        return response()->json([
            'tickets' => $tickets->map(function ($t) {
                return [
                    'id'            => $t->id,
                    'event_id'      => $t->event_id,
                    'ticket_number' => $t->ticket_number,
                    'ticket_code'   => $t->ticket_code,
                    'qr_code'       => $t->qr_code,
                    'group_id'=>$t->group_id,
                    'group_size'=>$t->group_size,
                    'quantity_used'=>$t->quantity_used,
                    'status'        => $t->status,
                    'price'         => $t->price,
                    'created_at'    => $t->created_at,
                ];
            })
        ]);
    }

     public function getTicketsByEventAndStatus($eventId)
    {
        $tickets = Ticket::where('event_id', $eventId)
                         ->where('status', 'unused')
                         ->get();

        if ($tickets->isEmpty()) {
            return response()->json(['message' => 'No unused tickets found for this event'], 404);
        }

        return response()->json([
            'tickets' => $tickets->map(function ($t) {
                return [
                    'id'            => $t->id,
                    'event_id'      => $t->event_id,
                    'ticket_number' => $t->ticket_number,
                    'ticket_code'   => $t->ticket_code,
                    'qr_code'       => $t->qr_code,
                    'group_id'      => $t->group_id,
                    'group_size'    => $t->group_size,
                    'quantity_used' => $t->quantity_used,
                    'status'        => $t->status,
                    'price'         => $t->price,
                    'created_at'    => $t->created_at,
                ];
            })
        ]);
    }

    public function show($id)
    {
        $ticket = Ticket::findOrFail($id);
        return response()->json($ticket);
    }

    public function getTicketByReferenceNumber(Request $request)
    {
        // Step 1: Validate the incoming request data.
        $request->validate([
            'mpesa_reference' => 'required|string',
        ]);

        $receiptNumber = $request->mpesa_reference;

        // Step 2: Log the incoming reference number to ensure it's being received correctly.
        Log::info('Received request for Mpesa reference number: ' . $receiptNumber);

        // Step 3: Look for tickets associated with this receipt number.
        // We use 'where' and 'get' to return a collection, which can be empty.
        $tickets = Ticket::where('mpesa_reference', $receiptNumber)->get();

        // Step 4: Log the results of the database query.
        Log::info('Database query results. Number of tickets found: ' . $tickets->count());

        // Step 5: CORRECTED LOGIC.
        // The condition should check if the collection is empty, and if so, return the 404 message.
        // If the collection is NOT empty, we proceed to return the tickets.
        if ($tickets->isEmpty()) {
            Log::warning('No tickets found for reference number ' . $receiptNumber);
            return response()->json([
                'message' => 'No tickets found for this Mpesa reference number.',
            ], 404);
        }

        // Step 6: Log the data we are about to return to the client.
        Log::info('Successfully found tickets. Returning data.');

        // Step 7: Return the mapped tickets if the collection is not empty.
        return response()->json([
            'tickets' => $tickets->map(function ($t) {
                return [
                    'id'            => $t->id,
                    'event_id'      => $t->event_id,
                    'ticket_number' => $t->ticket_number,
                    'ticket_code'   => $t->ticket_code,
                    'qr_code'       => $t->qr_code,
                    'group_id'      => $t->group_id,
                    'group_size'    => $t->group_size,
                    'quantity_used' => $t->quantity_used,
                    'status'        => $t->status,
                    'price'         => $t->price,
                    'created_at'    => $t->created_at,
                ];
            })
        ]);
    }


    public function update(Request $request, $id)
    {
        $ticket = Ticket::findOrFail($id);

        $ticket->update($request->only([
            'phone_number',
            'is_paid',
            'purchased_at',
        ]));

        return response()->json($ticket);
    }

    public function destroy($id)
    {
        $ticket = Ticket::findOrFail($id);
        $ticket->delete();

        return response()->json(['message' => 'Ticket deleted successfully']);
    }

public function getByReference(Request $request)
    {
        $request->validate([
            'reference' => 'required|string',
        ]);

        $tickets = Ticket::where('mpesa_reference', $request->reference)->get();

        if ($tickets->isEmpty()) {
            return response()->json([
                'message' => 'No tickets found for this reference',
            ], 404);
        }

        return response()->json($tickets);
    }

    public function useTicket(Request $request)
    {
        $request->validate([
            'ticket_code' => 'required|string',
        ]);

        $ticket = Ticket::where('ticket_code', $request->ticket_code)->first();

        if (!$ticket) {
            return response()->json(['message' => 'Invalid ticket code.'], 404);
        } elseif ($ticket->status === 'used') {
            return response()->json(['message' => 'Ticket has already been used.'], 400);
        } elseif ($ticket->group_id) {
            $groupSize = $ticket->group_size ?? 1;
            $quantityUsed = $ticket->quantity_used ?? 0;

            if ($quantityUsed >= $groupSize) {
                return response()->json(['message' => 'This group ticket is already fully used.'], 400);
            } else {
                Ticket::where('group_id', $ticket->group_id)->increment('quantity_used');
                $updatedTicket = Ticket::where('group_id', $ticket->group_id)->first();
                $newQuantityUsed = $updatedTicket->quantity_used;

                if ($newQuantityUsed >= $groupSize) {
                    Ticket::where('group_id', $ticket->group_id)->update(['status' => 'used']);
                }

                return response()->json([
                    'message' => 'Group ticket successfully validated and used.',
                    'remaining_quantity' => $groupSize - $newQuantityUsed,
                    'status' => $updatedTicket->status,
                    'ticket_code' => $ticket->ticket_code,
                    'group_id' => $ticket->group_id
                ], 200);
            }
        } else {
            $ticket->update(['status' => 'used']);

            return response()->json([
                'message' => 'Ticket successfully validated and used.',
                'status' => 'used',
                'ticket_code' => $ticket->ticket_code
            ], 200);
        }
    }
}
