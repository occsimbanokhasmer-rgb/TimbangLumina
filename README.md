## My system: TimbangLumina: Weighbridge Tickets - FINAL

**Developer:** Khasmer Jhalil Simbano (BSIT-3B)

### The problem in my own words
The truck weighbridge near the port writes its weight tickets by hand, so mistakes happen easily. Customers dispute the net weight of their loads, and at the end of the day the total fees collected don't match the cash. My system will record every weighing, compute the net weight and the fee automatically, and keep a clear record of each ticket.

### Roles
| Role | What they can do |
| --- | --- |
| Operator | Log in, manage trucks and customers, create and print weigh tickets, and see their own daily total. Cannot edit a ticket after it is printed. |
| Supervisor | See all tickets and every operator's daily total, and void a ticket by giving a reason. |

### Resources (my database tables)
| Resource | Fields |
| --- | --- |
| Users | id, name, username, password_hash, role |
| Trucks | id, plate_number, owner_name |
| Customers | id, name, contact_number, address |
| Weigh tickets | id, truck_id, customer_id, operator_id, gross_weight, tare_weight, net_weight, fee, status, printed_at, void_reason, voided_by, created_at |

### Key feature
The system computes net weight (gross minus tare), picks the fee from the weight bracket, and totals each operator's tickets per day. This must be checked in PHP because React runs in the browser, where anyone can change the values, while the PHP server is the only place the rules can truly be enforced.

### Rules (who can do what)
- An operator can create a ticket but cannot edit it once it has been printed.
- Only a supervisor can void a ticket, and a reason is required.
- A voided ticket is never deleted; the original record and the reason are kept.
- Every PHP endpoint checks the user's role on the server before doing anything.